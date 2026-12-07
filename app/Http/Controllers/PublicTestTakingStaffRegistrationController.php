<?php

namespace App\Http\Controllers;

use App\Jobs\SendTestTakingStaffRegistrationTelegramNotification;
use App\Models\TestTakingStaffDocumentRequirement;
use App\Models\TestTakingStaffRank;
use App\Models\TestTakingStaffRegistration;
use App\Support\UploadStorage;
use GuzzleHttp\Psr7\Utils;
use Illuminate\Http\Client\Response as HttpResponse;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PublicTestTakingStaffRegistrationController extends Controller
{
    private const MAX_TOTAL_UPLOAD_BYTES = 52428800;
    private const MOBILE_MAX_TOTAL_UPLOAD_BYTES = 52428800;
    private const MAX_SINGLE_FILE_UPLOAD_KILOBYTES = 15360;
    private const SUCCESS_TITLE = 'ការចុះឈ្មោះជោគជ័យ';
    private const SUCCESS_MESSAGE = 'ការចុះឈ្មោះបុគ្គលិកសាកល្បងបានជោគជ័យ។';
    private const SUCCESS_DESCRIPTION = 'ព័ត៌មានរបស់អ្នកត្រូវបានបញ្ជូនរួចរាល់។ សូមរង់ចាំការត្រួតពិនិត្យពីក្រុមការងារ។';
    private const TOTAL_UPLOAD_ERROR = 'Total upload size is too large. Keep each file at or below 15 MB and total uploads at or below 50 MB.';
    private const ALLOWED_DOCUMENT_EXTENSIONS = 'pdf,jpg,jpeg,png,webp,gif,bmp,heic,heif,tiff,tif,doc,docx,xls,xlsx,ppt,pptx,csv,txt,zip,rar,7z';

    public function store(Request $request): JsonResponse|Response
    {
        if ($request->input('test_taking_staff_rank_id') === '__custom__') {
            $request->merge([
                'test_taking_staff_rank_id' => null,
            ]);
        }

        $documentRequirements = TestTakingStaffDocumentRequirement::query()
            ->select(['id', 'slug'])
            ->where('is_active', true)
            ->ordered()
            ->get();

        $rules = [
            'name_kh' => ['required', 'string', 'max:255'],
            'name_latin' => ['required', 'string', 'max:255'],
            'id_number' => ['nullable', 'string', 'max:100', Rule::unique('test_taking_staff_registrations', 'id_number')],
            'test_taking_staff_rank_id' => ['nullable', Rule::exists('test_taking_staff_ranks', 'id')],
            'test_taking_staff_rank_name' => ['nullable', 'string', 'max:255', 'required_without:test_taking_staff_rank_id'],
            'date_of_birth' => ['required', 'date', 'before:today'],
            'military_service_day' => ['required', 'date', 'before_or_equal:today'],
            'phone_number' => ['required', 'regex:/^\+?[0-9]{8,15}$/'],
            'avatar_image' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
        ];

        foreach ($documentRequirements as $documentRequirement) {
            $rules["document_files.{$documentRequirement->id}"] = ['nullable', 'array'];
            $rules["document_files.{$documentRequirement->id}.*"] = ['file', 'mimes:'.self::ALLOWED_DOCUMENT_EXTENSIONS, 'max:'.self::MAX_SINGLE_FILE_UPLOAD_KILOBYTES];
        }

        $validated = $request->validate($rules);
        $uploadedDocumentBatches = $request->file('document_files', []);

        if (! is_array($uploadedDocumentBatches)) {
            $uploadedDocumentBatches = [];
        }

        $aggregateUploadLimit = $this->resolveAggregateUploadLimit($request);

        $this->ensureAggregateUploadLimit(
            [
                $request->file('avatar_image'),
                $uploadedDocumentBatches,
            ],
            self::TOTAL_UPLOAD_ERROR,
            $aggregateUploadLimit,
        );

        $folder = 'test-taking-staff-registrations/'.Str::uuid();
        $avatar = $request->file('avatar_image');
        $storedPaths = [];

        try {
            $storedAvatarPath = $this->storeAvatar($avatar, $folder);
            $storedPaths[] = $storedAvatarPath;
            $documents = [];

            foreach ($documentRequirements as $documentRequirement) {
                $files = $uploadedDocumentBatches[$documentRequirement->id] ?? [];

                if (! is_array($files)) {
                    $files = $files instanceof UploadedFile ? [$files] : [];
                }

                foreach ($files as $file) {
                    if (! $file instanceof UploadedFile) {
                        continue;
                    }

                    $storedDocument = $this->storeDocument($file, $folder, $documentRequirement->slug);

                    if (filled($storedDocument['file_path'] ?? null)) {
                        $storedPaths[] = $storedDocument['file_path'];
                    }

                    $documents[] = [
                        'test_taking_staff_document_requirement_id' => $documentRequirement->id,
                        ...$storedDocument,
                    ];
                }
            }

            $registration = DB::transaction(function () use ($validated, $avatar, $storedAvatarPath, $documents) {
                $resolvedRankId = $this->resolveTestTakingStaffRankId($validated);

                $registration = TestTakingStaffRegistration::create([
                    'name_kh' => $validated['name_kh'],
                    'name_latin' => $validated['name_latin'],
                    'id_number' => $validated['id_number'] ?? null,
                    'test_taking_staff_rank_id' => $resolvedRankId,
                    'date_of_birth' => $validated['date_of_birth'],
                    'military_service_day' => $validated['military_service_day'],
                    'phone_number' => $validated['phone_number'],
                    'avatar_path' => $storedAvatarPath,
                    'avatar_original_name' => $avatar?->getClientOriginalName(),
                    'submitted_at' => now(),
                ]);

                if ($documents !== []) {
                    $timestamp = now();
                    $registration->documents()->getModel()->newQuery()->insert(
                        array_map(fn (array $document) => [
                            'test_taking_staff_registration_id' => $registration->id,
                            ...$document,
                            'created_at' => $timestamp,
                            'updated_at' => $timestamp,
                        ], $documents)
                    );
                }

                return $registration;
            });
        } catch (\Throwable $exception) {
            UploadStorage::delete($storedPaths);

            throw $exception;
        }

        $this->queueTelegramRegistrationNotification($registration);

        if ($request->expectsJson()) {
            return response()->json([
                'message' => self::SUCCESS_MESSAGE,
                'id' => $registration->id,
            ], 201);
        }

        $request->session()->flash('status_title', self::SUCCESS_TITLE);
        $request->session()->flash('status', self::SUCCESS_DESCRIPTION);

        return response()->view('public.test-taking-staff-register', $this->successPageData(), 201);
    }

    /**
     * @param  array<string, mixed>  $validated
     */
    private function resolveTestTakingStaffRankId(array $validated): int
    {
        $selectedRankId = $validated['test_taking_staff_rank_id'] ?? null;

        if (filled($selectedRankId)) {
            return (int) $selectedRankId;
        }

        $newRankName = trim((string) ($validated['test_taking_staff_rank_name'] ?? ''));

        if ($newRankName === '') {
            throw ValidationException::withMessages([
                'test_taking_staff_rank_id' => 'Please select a rank or provide a new one.',
            ]);
        }

        $existingRank = TestTakingStaffRank::query()
            ->where('name_kh', $newRankName)
            ->first();

        if ($existingRank) {
            if (! $existingRank->is_active) {
                $existingRank->forceFill(['is_active' => true])->save();
            }

            return (int) $existingRank->id;
        }

        $nextSortOrder = ((int) TestTakingStaffRank::query()->max('sort_order')) + 1;
        $rank = TestTakingStaffRank::query()->create([
            'name_kh' => $newRankName,
            'name_en' => $newRankName,
            'sort_order' => max(1, $nextSortOrder),
            'is_active' => true,
        ]);

        return (int) $rank->id;
    }

    private function storeAvatar(?UploadedFile $avatar, string $folder): string
    {
        if (! $avatar) {
            abort(422, 'Avatar image is required.');
        }

        return UploadStorage::storeAs(
            $avatar,
            $folder,
            'avatar-'.Str::uuid().'.'.UploadStorage::safeExtension($avatar),
        );
    }

    /**
     * @return array<string, string|null>
     */
    private function storeDocument(UploadedFile $file, string $folder, string $slug): array
    {
        $path = UploadStorage::storeAs(
            $file,
            $folder,
            $slug.'-'.Str::uuid().'.'.UploadStorage::safeExtension($file),
        );

        return [
            'file_path' => $path,
            'original_name' => $file->getClientOriginalName(),
        ];
    }

    private function queueTelegramRegistrationNotification(TestTakingStaffRegistration $registration): void
    {
        if (! $this->telegramNotificationsEnabled()) {
            return;
        }

        try {
            $pendingDispatch = SendTestTakingStaffRegistrationTelegramNotification::dispatch($registration)->afterResponse();
            unset($pendingDispatch);
        } catch (\Throwable $exception) {
            Log::warning('Unable to queue Telegram test-taking staff registration notification.', [
                'registration_id' => $registration->id,
                'message' => $exception->getMessage(),
            ]);
        }
    }

    public function sendTelegramRegistrationNotification(TestTakingStaffRegistration $registration): void
    {
        if (! $this->telegramNotificationsEnabled()) {
            return;
        }

        $botToken = config('services.telegram.bot_token');
        $chatId = config('services.telegram.chat_id');

        if (! $botToken || ! $chatId) {
            return;
        }

        $registration->loadMissing([
            'rank:id,name_kh,name_en',
            'documents.documentRequirement:id,name_kh,name_en,send_to_telegram',
        ]);

        $message = $this->buildTelegramRegistrationMessage($registration);

        try {
            $result = $this->dispatchTelegramRegistrationNotification($registration, $chatId, $botToken, $message);
            $response = $result['primary'];
            $fallbackResponse = $result['fallback'];

            if ($response?->successful() || $fallbackResponse?->successful()) {
                return;
            }

            Log::warning('Telegram test-taking staff registration notification failed.', [
                'registration_id' => $registration->id,
                'status' => $response?->status(),
                'response' => $response?->body(),
                'fallback_status' => $fallbackResponse?->status(),
                'fallback_response' => $fallbackResponse?->body(),
            ]);
        } catch (\Throwable $exception) {
            $sslRetryResponse = null;
            $sslRetryFallbackResponse = null;
            $exceptionTextFallback = null;

            if ($this->isTelegramSslException($exception)) {
                try {
                    $retryResult = $this->dispatchTelegramRegistrationNotification(
                        $registration,
                        $chatId,
                        $botToken,
                        $message,
                        true
                    );

                    $sslRetryResponse = $retryResult['primary'];
                    $sslRetryFallbackResponse = $retryResult['fallback'];

                    if ($sslRetryResponse?->successful() || $sslRetryFallbackResponse?->successful()) {
                        return;
                    }
                } catch (\Throwable $retryException) {
                    Log::warning('Telegram test-taking staff SSL retry threw an exception.', [
                        'registration_id' => $registration->id,
                        'message' => $retryException->getMessage(),
                    ]);
                }
            }

            try {
                $exceptionTextFallback = $this->sendTelegramTextMessage(
                    $chatId,
                    $botToken,
                    $message,
                    $this->isTelegramSslException($exception)
                );

                if ($exceptionTextFallback->successful()) {
                    Log::warning('Telegram test-taking staff media notification failed, but text fallback succeeded.', [
                        'registration_id' => $registration->id,
                        'message' => $exception->getMessage(),
                    ]);

                    return;
                }
            } catch (\Throwable $fallbackException) {
                Log::warning('Telegram test-taking staff exception text fallback threw an exception.', [
                    'registration_id' => $registration->id,
                    'message' => $fallbackException->getMessage(),
                ]);
            }

            Log::warning('Telegram test-taking staff registration notification threw an exception.', [
                'registration_id' => $registration->id,
                'message' => $exception->getMessage(),
                'ssl_retry_status' => $sslRetryResponse?->status(),
                'ssl_retry_response' => $sslRetryResponse?->body(),
                'ssl_retry_fallback_status' => $sslRetryFallbackResponse?->status(),
                'ssl_retry_fallback_response' => $sslRetryFallbackResponse?->body(),
                'exception_text_fallback_status' => $exceptionTextFallback?->status(),
                'exception_text_fallback_response' => $exceptionTextFallback?->body(),
            ]);
        }
    }

    /**
     * @return array{primary: HttpResponse|null, fallback: HttpResponse|null}
     */
    private function dispatchTelegramRegistrationNotification(
        TestTakingStaffRegistration $registration,
        string $chatId,
        string $botToken,
        string $message,
        bool $forceWithoutVerifying = false
    ): array {
        if (! $this->telegramAttachmentsEnabled()) {
            return [
                'primary' => $this->sendTelegramTextMessage($chatId, $botToken, $message, $forceWithoutVerifying),
                'fallback' => null,
            ];
        }

        $attachments = $this->preferredTelegramAttachments($registration);

        if ($attachments->isNotEmpty()) {
            return $this->sendTelegramRegistrationMediaDocuments(
                $registration,
                $attachments,
                $chatId,
                $botToken,
                $message,
                $forceWithoutVerifying
            );
        }

        $primaryResponse = $this->sendTelegramTextMessage($chatId, $botToken, $message, $forceWithoutVerifying);

        if ($primaryResponse->successful()) {
            return ['primary' => $primaryResponse, 'fallback' => null];
        }

        $fallbackResponse = $this->sendTelegramFallbackDocument(
            $registration,
            $chatId,
            $botToken,
            $message,
            $forceWithoutVerifying
        );

        return ['primary' => $primaryResponse, 'fallback' => $fallbackResponse];
    }

    /**
     * @param  Collection<int, array{path: string, original_name: string}>  $attachments
     * @return array{primary: HttpResponse|null, fallback: HttpResponse|null}
     */
    private function sendTelegramRegistrationMediaDocuments(
        TestTakingStaffRegistration $registration,
        Collection $attachments,
        string $chatId,
        string $botToken,
        string $message,
        bool $forceWithoutVerifying = false
    ): array {
        $primaryResponse = $this->sendTelegramRegistrationMediaGroup(
            $registration,
            $attachments,
            $chatId,
            $botToken,
            $message,
            $forceWithoutVerifying
        );

        if ($primaryResponse?->successful()) {
            return ['primary' => $primaryResponse, 'fallback' => null];
        }

        $fallbackMediaResponse = $this->sendTelegramRegistrationMediaIndividually(
            $registration,
            $attachments,
            $chatId,
            $botToken,
            $message,
            $forceWithoutVerifying
        );

        if ($fallbackMediaResponse?->successful()) {
            return ['primary' => $primaryResponse, 'fallback' => $fallbackMediaResponse];
        }

        return [
            'primary' => $primaryResponse,
            'fallback' => $this->sendTelegramTextMessage($chatId, $botToken, $message, $forceWithoutVerifying),
        ];
    }

    /**
     * @return Collection<int, array{path: string, original_name: string}>
     */
    private function preferredTelegramAttachments(TestTakingStaffRegistration $registration): Collection
    {
        $attachments = $this->selectedTelegramDocuments($registration)
            ->filter(fn ($document) => filled($document->file_path) && UploadStorage::exists($document->file_path))
            ->map(fn ($document) => [
                'path' => (string) $document->file_path,
                'original_name' => (string) ($document->original_name ?: basename((string) $document->file_path)),
            ]);

        if (filled($registration->avatar_path) && UploadStorage::exists($registration->avatar_path)) {
            $attachments = collect([[
                'path' => (string) $registration->avatar_path,
                'original_name' => (string) ($registration->avatar_original_name ?: basename((string) $registration->avatar_path)),
            ]])->concat($attachments);
        }

        return $attachments
            ->unique('path')
            ->values();
    }

    /**
     * @param  array{path: string, original_name: string}  $attachment
     */
    private function sendTelegramRegistrationMedia(
        TestTakingStaffRegistration $registration,
        array $attachment,
        string $chatId,
        string $botToken,
        string $message,
        bool $forceWithoutVerifying = false,
        ?string $caption = null
    ): HttpResponse {
        $storedPath = (string) ($attachment['path'] ?? '');
        $contents = $this->readUploadContents($storedPath);

        if ($contents === null) {
            Log::warning('Telegram test-taking staff attachment missing on disk.', [
                'registration_id' => $registration->id,
                'file_path' => $attachment['path'],
            ]);

            return $this->sendTelegramTextMessage($chatId, $botToken, $message, $forceWithoutVerifying);
        }

        $filename = ($attachment['original_name'] ?? null) ?: basename($storedPath);
        $payload = [
            'chat_id' => $chatId,
        ];
        $captionText = $caption ?? $message;

        if (filled($captionText)) {
            $payload['caption'] = Str::limit($captionText, 900, '...');
        }

        return $this->telegramRequest($forceWithoutVerifying)
            ->attach('document', $this->attachableContents($contents), $filename)
            ->post("https://api.telegram.org/bot{$botToken}/sendDocument", $this->telegramPayload($payload));
    }

    private function sendTelegramTextMessage(
        string $chatId,
        string $botToken,
        string $message,
        bool $forceWithoutVerifying = false
    ): HttpResponse {
        return $this->telegramRequest($forceWithoutVerifying)
            ->asForm()
            ->post("https://api.telegram.org/bot{$botToken}/sendMessage", $this->telegramPayload([
                'chat_id' => $chatId,
                'text' => $message,
            ]));
    }

    private function sendTelegramFallbackDocument(
        TestTakingStaffRegistration $registration,
        string $chatId,
        string $botToken,
        string $message,
        bool $forceWithoutVerifying = false
    ): ?HttpResponse {
        $attachment = $this->preferredTelegramAttachments($registration)->first();

        if (! is_array($attachment)) {
            return null;
        }

        return $this->sendTelegramRegistrationMedia(
            $registration,
            $attachment,
            $chatId,
            $botToken,
            $message,
            $forceWithoutVerifying
        );
    }

    /**
     * @param  Collection<int, array{path: string, original_name: string}>  $attachments
     */
    private function sendTelegramRegistrationMediaGroup(
        TestTakingStaffRegistration $registration,
        Collection $attachments,
        string $chatId,
        string $botToken,
        string $message,
        bool $forceWithoutVerifying = false
    ): ?HttpResponse {
        $attachments = $attachments->values();

        if ($attachments->isEmpty()) {
            return null;
        }

        if ($attachments->count() === 1) {
            return $this->sendTelegramRegistrationMedia(
                $registration,
                $attachments->first(),
                $chatId,
                $botToken,
                $message,
                $forceWithoutVerifying
            );
        }

        $lastResponse = null;
        $captionPending = true;
        $caption = Str::limit($message, 900, '...');

        foreach ($attachments->chunk(10) as $chunk) {
            $request = $this->telegramRequest($forceWithoutVerifying);
            $media = [];
            $validIndex = 0;

            foreach ($chunk as $attachment) {
                $storedPath = (string) ($attachment['path'] ?? '');
                $contents = $this->readUploadContents($storedPath);

                if ($contents === null) {
                    Log::warning('Telegram test-taking staff attachment missing on disk.', [
                        'registration_id' => $registration->id,
                        'file_path' => $attachment['path'],
                    ]);
                    continue;
                }

                $attachName = 'document_'.$validIndex;
                $request = $request->attach($attachName, $this->attachableContents($contents), ($attachment['original_name'] ?? null) ?: basename($storedPath));

                $mediaItem = [
                    'type' => 'document',
                    'media' => 'attachment://'.$attachName,
                ];

                if ($captionPending && $validIndex === 0) {
                    $mediaItem['caption'] = $caption;
                    $captionPending = false;
                }

                $media[] = $mediaItem;
                $validIndex++;
            }

            if ($media === []) {
                continue;
            }

            $response = $request->post(
                "https://api.telegram.org/bot{$botToken}/sendMediaGroup",
                $this->telegramPayload([
                    'chat_id' => $chatId,
                    'media' => json_encode($media, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                ])
            );

            $lastResponse = $response;

            if (! $response->successful()) {
                return $response;
            }
        }

        return $lastResponse;
    }

    /**
     * @param  Collection<int, array{path: string, original_name: string}>  $attachments
     */
    private function sendTelegramRegistrationMediaIndividually(
        TestTakingStaffRegistration $registration,
        Collection $attachments,
        string $chatId,
        string $botToken,
        string $message,
        bool $forceWithoutVerifying = false
    ): ?HttpResponse {
        $lastResponse = null;

        foreach ($attachments->values() as $index => $attachment) {
            $response = $this->sendTelegramRegistrationMedia(
                $registration,
                $attachment,
                $chatId,
                $botToken,
                $message,
                $forceWithoutVerifying,
                $index === 0 ? $message : null
            );

            $lastResponse = $response;

            if (! $response->successful()) {
                return $response;
            }
        }

        return $lastResponse;
    }

    private function isTelegramSslException(\Throwable $exception): bool
    {
        if (! config('services.telegram.verify_ssl', true)) {
            return false;
        }

        return str_contains(strtolower($exception->getMessage()), 'ssl certificate');
    }

    private function telegramNotificationsEnabled(): bool
    {
        return filter_var(config('services.telegram.enabled', false), FILTER_VALIDATE_BOOLEAN) === true;
    }

    private function telegramAttachmentsEnabled(): bool
    {
        return filter_var(config('services.telegram.send_attachments', true), FILTER_VALIDATE_BOOLEAN) === true;
    }

    private function buildTelegramRegistrationMessage(TestTakingStaffRegistration $registration): string
    {
        $documentLabels = $this->selectedTelegramDocuments($registration)
            ->map(fn ($document) => $document->documentRequirement?->name_kh ?: $document->original_name)
            ->filter()
            ->implode(', ');

        return implode("\n", [
            'ទទួលបានការចុះឈ្មោះបុគ្គលិកសាកល្បងថ្មី',
            'ឈ្មោះ (ខ្មែរ): '.$registration->name_kh,
            'ឈ្មោះ (ឡាតាំង): '.$registration->name_latin,
            'អត្តលេខ: '.($registration->id_number ?: '-'),
            'ឋានន្តរស័ក្តិ: '.($registration->rank?->name_kh ?? $registration->rank?->name_en ?? '-'),
            'លេខទូរស័ព្ទ: '.$registration->phone_number,
            'ថ្ងៃខែឆ្នាំកំណើត: '.optional($registration->date_of_birth)->format('d/m/Y'),
            'ថ្ងៃខែឆ្នាំ ចូលទ័ព : '.optional($registration->military_service_day)->format('d/m/Y'),
            'ឯកសារភ្ជាប់: '.($documentLabels !== '' ? $documentLabels : 'គ្មាន'),
            'បានចុះឈ្មោះនៅម៉ោង: '.optional($registration->submitted_at)->timezone('Asia/Phnom_Penh')->format('d/m/Y h:i:s A'),
        ]);
    }

    private function selectedTelegramDocuments(TestTakingStaffRegistration $registration): Collection
    {
        return $registration->documents
            ->filter(function ($document): bool {
                $requirement = $document->documentRequirement;

                if (! $requirement || ! filled($document->file_path)) {
                    return false;
                }

                return (bool) ($requirement->send_to_telegram ?? false);
            })
            ->values();
    }

    private function telegramRequest(bool $forceWithoutVerifying = false)
    {
        $timeout = max(5, (int) config('services.telegram.timeout', 30));
        $connectTimeout = max(2, (int) config('services.telegram.connect_timeout', 10));
        $retryTimes = max(1, (int) config('services.telegram.retry_times', 3));
        $retryDelay = max(0, (int) config('services.telegram.retry_delay_ms', 1200));

        $request = Http::timeout($timeout)
            ->connectTimeout($connectTimeout)
            ->retry(
                $retryTimes,
                $retryDelay,
                function (\Throwable $exception): bool {
                    if ($exception instanceof \Illuminate\Http\Client\ConnectionException) {
                        return true;
                    }

                    $message = strtolower($exception->getMessage());

                    return str_contains($message, 'timed out')
                        || str_contains($message, 'could not connect')
                        || str_contains($message, 'connection reset')
                        || str_contains($message, 'temporarily unavailable');
                },
                false
            );

        $proxy = $this->telegramProxy();

        if ($proxy !== null) {
            $request = $request->withOptions(['proxy' => $proxy]);
        }

        // Never silently drop TLS verification: that would expose the bot token and
        // applicant data. Operators may only opt out explicitly via TELEGRAM_VERIFY_SSL.
        if (! config('services.telegram.verify_ssl', true)) {
            $request = $request->withoutVerifying();
        }

        return $request->acceptJson();
    }

    /**
     * @return array{http?: string, https?: string}|string|null
     */
    private function telegramProxy()
    {
        $proxy = trim((string) config('services.telegram.proxy', ''));

        if ($proxy !== '') {
            return $proxy;
        }

        $httpProxy = trim((string) config('services.telegram.http_proxy', ''));
        $httpsProxy = trim((string) config('services.telegram.https_proxy', ''));

        $scopedProxy = array_filter(
            [
                'http' => $httpProxy,
                'https' => $httpsProxy,
            ],
            fn (string $value) => $value !== ''
        );

        return $scopedProxy === [] ? null : $scopedProxy;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function telegramPayload(array $payload): array
    {
        $messageThreadId = config('services.telegram.message_thread_id');

        if (filled($messageThreadId)) {
            $payload['message_thread_id'] = (int) $messageThreadId;
        }

        return $payload;
    }

    private function resolveAggregateUploadLimit(Request $request): int
    {
        return $this->isMobileRequest($request)
            ? self::MOBILE_MAX_TOTAL_UPLOAD_BYTES
            : self::MAX_TOTAL_UPLOAD_BYTES;
    }

    private function isMobileRequest(Request $request): bool
    {
        $userAgent = strtolower((string) $request->userAgent());

        if ($userAgent === '') {
            return false;
        }

        return (bool) preg_match('/android|iphone|ipad|ipod|iemobile|opera mini|mobile/i', $userAgent);
    }

    private function ensureAggregateUploadLimit(mixed $files, string $message, int $maxBytes): void
    {
        if ($this->sumUploadedFileSizes($files) <= $maxBytes) {
            return;
        }

        throw ValidationException::withMessages([
            'upload_total' => $message,
        ]);
    }

    private function sumUploadedFileSizes(mixed $files): int
    {
        if ($files instanceof UploadedFile) {
            return $files->getSize() ?: 0;
        }

        if (is_array($files)) {
            return array_sum(array_map(fn (mixed $file) => $this->sumUploadedFileSizes($file), $files));
        }

        return 0;
    }

    private function readUploadContents(?string $path): ?string
    {
        if (! filled($path) || ! UploadStorage::exists($path)) {
            return null;
        }

        $contents = UploadStorage::readDisk($path)->get($path);

        return is_string($contents) ? $contents : null;
    }

    /**
     * Laravel's HTTP client drops multipart parts whose 'contents' value is
     * falsy (it runs the pending file through array_filter). An empty file
     * would silently vanish from the request, so wrap that one case in a
     * stream, which array_filter never treats as falsy.
     */
    private function attachableContents(string $contents): mixed
    {
        return $contents === '' ? Utils::streamFor($contents) : $contents;
    }

    /**
     * @return array<string, mixed>
     */
    private function successPageData(): array
    {
        return [
            'portalContent' => null,
            'ranks' => collect(),
            'documentRequirements' => collect(),
        ];
    }
}
