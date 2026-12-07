<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\DocumentRequirement;
use App\Models\PortalContent;
use App\Support\UploadStorage;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicTraineeLookupController extends Controller
{
    public const SESSION_KEY = 'trainee_application_id';

    private const ALLOWED_DOCUMENT_EXTENSIONS = 'pdf,jpg,jpeg,png,webp,gif,heic,heif,doc,docx';

    private const MAX_FILE_KILOBYTES = 15360;

    private const MAX_FILES_PER_UPLOAD = 10;

    public function create(Request $request): Response|RedirectResponse
    {
        if ($this->resolveSessionApplication($request)) {
            return redirect()->route('trainee.profile.show');
        }

        return response()
            ->view('public.trainee-check')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'id_number' => ['required', 'string', 'max:100'],
        ], [
            'id_number.required' => 'សូមបញ្ចូលអត្តលេខ។',
        ]);

        $idNumber = preg_replace('/\s+/', ' ', trim($validated['id_number'])) ?? '';
        $variants = $this->idNumberVariants($idNumber);

        $application = $variants === []
            ? null
            : Application::query()
                ->where(function ($query) use ($variants): void {
                    foreach ($variants as $variant) {
                        $query->orWhereRaw('LOWER(TRIM(id_number)) = ?', [$variant]);
                    }
                })
                ->orderByDesc('submitted_at')
                ->orderByDesc('id')
                ->first();

        if (! $application) {
            throw ValidationException::withMessages([
                'id_number' => 'អត្តលេខមិនត្រឹមត្រូវទេ ឬមិនទាន់មានទិន្នន័យសិក្ខាកាមក្នុងប្រព័ន្ធ។',
            ]);
        }

        // New session ID on "login" to prevent session fixation.
        $request->session()->regenerate();
        $request->session()->put(self::SESSION_KEY, $application->id);

        return redirect()->route('trainee.profile.show');
    }

    public function profile(Request $request): View|RedirectResponse
    {
        $sessionApplication = $this->resolveSessionApplication($request);

        if (! $sessionApplication) {
            $request->session()->forget(self::SESSION_KEY);

            return redirect()->route('trainee.check');
        }

        $matchingApplications = $this->applicationsForTrainee($sessionApplication);

        $requestedApplicationId = $request->integer('application');
        $application = $requestedApplicationId > 0
            ? ($matchingApplications->firstWhere('id', $requestedApplicationId) ?? $sessionApplication)
            : $sessionApplication;

        if ($application->id !== $sessionApplication->id) {
            $request->session()->put(self::SESSION_KEY, $application->id);
        }

        $application->load(['rank', 'course', 'culturalLevel', 'applicationDocuments.documentRequirement']);

        // Same files as the admin page: active requirements, plus any requirement
        // (even one deactivated later) that still holds uploaded files for this application.
        $requirementIdsWithFiles = $application->applicationDocuments
            ->filter(fn (ApplicationDocument $doc) => $doc->status === ApplicationDocument::STATUS_HAVE && filled($doc->file_path))
            ->pluck('document_requirement_id')
            ->filter()
            ->unique()
            ->values()
            ->all();

        $documentRequirements = DocumentRequirement::query()
            ->where(fn ($query) => $query
                ->where('is_active', true)
                ->orWhereIn('id', $requirementIdsWithFiles))
            ->ordered()
            ->get();

        $avatarDocument = $this->resolveAvatarDocument($application);

        return view('public.trainee-profile', [
            'application' => $application,
            'matchingApplications' => $matchingApplications,
            'documentRequirements' => $documentRequirements,
            'hasAvatarPhoto' => $avatarDocument !== null,
            'avatarVersion' => $avatarDocument?->id,
            'portalContent' => PortalContent::query()->first(),
        ]);
    }

    public function avatar(Request $request): StreamedResponse|RedirectResponse
    {
        $application = $this->resolveSessionApplication($request);

        if (! $application) {
            return redirect()->route('trainee.check');
        }

        $application->load('applicationDocuments.documentRequirement');
        $avatarDocument = $this->resolveAvatarDocument($application);

        abort_unless($avatarDocument && filled($avatarDocument->file_path) && UploadStorage::exists($avatarDocument->file_path), 404);

        return UploadStorage::readDisk($avatarDocument->file_path)
            ->response($avatarDocument->file_path);
    }

    public function showDocument(Request $request, ApplicationDocument $applicationDocument): StreamedResponse|RedirectResponse
    {
        $application = $this->resolveAuthorizedDocumentApplication($request, $applicationDocument);

        if (! $application) {
            return redirect()->route('trainee.check');
        }

        abort_unless(
            $applicationDocument->status === ApplicationDocument::STATUS_HAVE
            && filled($applicationDocument->file_path)
            && UploadStorage::exists($applicationDocument->file_path),
            404
        );

        return UploadStorage::readDisk($applicationDocument->file_path)
            ->response($applicationDocument->file_path);
    }

    public function downloadDocument(Request $request, ApplicationDocument $applicationDocument): StreamedResponse|RedirectResponse
    {
        $application = $this->resolveAuthorizedDocumentApplication($request, $applicationDocument);

        if (! $application) {
            return redirect()->route('trainee.check');
        }

        abort_unless(
            $applicationDocument->status === ApplicationDocument::STATUS_HAVE
            && filled($applicationDocument->file_path)
            && UploadStorage::exists($applicationDocument->file_path),
            404
        );

        return UploadStorage::readDisk($applicationDocument->file_path)->download(
            $applicationDocument->file_path,
            $applicationDocument->original_name ?: basename((string) $applicationDocument->file_path),
        );
    }

    public function storeDocument(Request $request, DocumentRequirement $documentRequirement): RedirectResponse
    {
        $application = $this->resolveSessionApplication($request);

        if (! $application) {
            return redirect()->route('trainee.check');
        }

        abort_unless($documentRequirement->is_active, 404);

        $request->validate([
            'document_files' => ['required', 'array', 'min:1', 'max:'.self::MAX_FILES_PER_UPLOAD],
            'document_files.*' => ['file', 'mimes:'.self::ALLOWED_DOCUMENT_EXTENSIONS, 'max:'.self::MAX_FILE_KILOBYTES],
        ], [
            'document_files.required' => 'សូមជ្រើសរើសឯកសារយ៉ាងហោចណាស់មួយ។',
            'document_files.max' => 'អាចបញ្ចូលបានច្រើនបំផុត '.self::MAX_FILES_PER_UPLOAD.' ឯកសារក្នុងមួយដង។',
            'document_files.*.mimes' => 'ប្រភេទឯកសារមិនត្រូវបានអនុញ្ញាតទេ (PDF, រូបភាព, Word)។',
            'document_files.*.max' => 'ឯកសារនីមួយៗត្រូវមានទំហំមិនលើស 15 MB។',
            'document_files.*.uploaded' => 'បញ្ចូលឯកសារមិនបានសម្រេច។ សូមព្យាយាមម្តងទៀត។',
        ]);

        $folder = $this->documentFolderFor($application);
        $storedPaths = [];

        try {
            DB::transaction(function () use ($request, $application, $documentRequirement, $folder, &$storedPaths): void {
                // Drop "don't have" placeholder rows: the requirement now has real files.
                $application->applicationDocuments()
                    ->where('document_requirement_id', $documentRequirement->id)
                    ->where(fn ($query) => $query
                        ->where('status', '!=', ApplicationDocument::STATUS_HAVE)
                        ->orWhereNull('file_path'))
                    ->delete();

                foreach ($request->file('document_files', []) as $file) {
                    $path = UploadStorage::storeAs(
                        $file,
                        $folder,
                        $documentRequirement->slug.'-'.Str::uuid().'.'.UploadStorage::safeExtension($file),
                    );
                    $storedPaths[] = $path;

                    $application->applicationDocuments()->create([
                        'document_requirement_id' => $documentRequirement->id,
                        'status' => ApplicationDocument::STATUS_HAVE,
                        'file_path' => $path,
                        'original_name' => $file->getClientOriginalName(),
                    ]);
                }
            });
        } catch (\Throwable $exception) {
            UploadStorage::delete($storedPaths);
            report($exception);

            return redirect()
                ->route('trainee.profile.show', ['application' => $application->id])
                ->withErrors(['document_files' => 'បញ្ចូលឯកសារមិនបានសម្រេច។ សូមព្យាយាមម្តងទៀត។'])
                ->withFragment('documents');
        }

        return redirect()
            ->route('trainee.profile.show', ['application' => $application->id])
            ->with('document_status', 'បានបញ្ចូលឯកសារ "'.($documentRequirement->name_kh ?: $documentRequirement->name_en).'" ដោយជោគជ័យ។')
            ->withFragment('documents');
    }

    public function destroy(Request $request): RedirectResponse
    {
        $request->session()->forget(self::SESSION_KEY);

        return redirect()->route('trainee.check')
            ->with('status', 'អ្នកបានចាកចេញដោយជោគជ័យ។');
    }

    private function resolveSessionApplication(Request $request): ?Application
    {
        $applicationId = $request->session()->get(self::SESSION_KEY);

        if (! is_numeric($applicationId)) {
            return null;
        }

        return Application::query()->find((int) $applicationId);
    }

    private function resolveAuthorizedDocumentApplication(Request $request, ApplicationDocument $applicationDocument): ?Application
    {
        $sessionApplication = $this->resolveSessionApplication($request);

        if (! $sessionApplication) {
            return null;
        }

        // Compare as integers: some MySQL drivers return foreign keys as strings,
        // which made the strict check fail in production.
        $allowedIds = $this->applicationsForTrainee($sessionApplication)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        abort_unless(in_array((int) $applicationDocument->application_id, $allowedIds, true), 403);

        return $sessionApplication;
    }

    /**
     * Keep new uploads next to the application's existing files when possible.
     */
    private function documentFolderFor(Application $application): string
    {
        $existingPath = $application->applicationDocuments()
            ->whereNotNull('file_path')
            ->where('file_path', 'like', 'applications/%/%')
            ->value('file_path');

        if (is_string($existingPath) && $existingPath !== '') {
            $folder = dirname($existingPath);

            if ($folder !== '.' && $folder !== 'applications/documents') {
                return $folder;
            }
        }

        return 'applications/'.Str::uuid();
    }

    /**
     * @return Collection<int, Application>
     */
    private function applicationsForTrainee(Application $application): Collection
    {
        $variants = $this->idNumberVariants((string) $application->id_number);

        if ($variants === []) {
            return collect([$application]);
        }

        return Application::query()
            ->with('course')
            ->where(function ($query) use ($variants): void {
                foreach ($variants as $variant) {
                    $query->orWhereRaw('LOWER(TRIM(id_number)) = ?', [$variant]);
                }
            })
            ->orderByDesc('submitted_at')
            ->orderByDesc('id')
            ->get();
    }

    private function resolveAvatarDocument(Application $application): ?ApplicationDocument
    {
        $imageExtensions = ['jpg', 'jpeg', 'png', 'webp', 'gif'];

        $photoDocs = $application->applicationDocuments
            ->filter(function (ApplicationDocument $doc) use ($imageExtensions): bool {
                if ($doc->status !== ApplicationDocument::STATUS_HAVE || ! filled($doc->file_path)) {
                    return false;
                }

                $ext = strtolower(pathinfo((string) ($doc->original_name ?: $doc->file_path), PATHINFO_EXTENSION));

                return in_array($ext, $imageExtensions, true) && UploadStorage::exists($doc->file_path);
            })
            // Newest photo first: uploading a new military photo replaces the avatar.
            ->sortByDesc('id')
            ->values();

        return $photoDocs->first(fn (ApplicationDocument $doc) => $doc->documentRequirement?->slug === 'military-photos');
    }

    /**
     * @return list<string>
     */
    private function idNumberVariants(string $idNumber): array
    {
        $normalized = preg_replace('/\s+/', ' ', trim($idNumber)) ?? '';

        return collect([
            $normalized,
            $this->convertLocalizedDigits($normalized),
            $this->convertAsciiDigitsToKhmer($normalized),
        ])->map(fn (string $value) => Str::lower($value))
            ->filter(fn (string $value) => $value !== '')
            ->unique()
            ->values()
            ->all();
    }

    private function convertLocalizedDigits(string $value): string
    {
        return strtr($value, [
            '០' => '0',
            '១' => '1',
            '២' => '2',
            '៣' => '3',
            '៤' => '4',
            '៥' => '5',
            '៦' => '6',
            '៧' => '7',
            '៨' => '8',
            '៩' => '9',
        ]);
    }

    private function convertAsciiDigitsToKhmer(string $value): string
    {
        return strtr($value, [
            '0' => '០',
            '1' => '១',
            '2' => '២',
            '3' => '៣',
            '4' => '៤',
            '5' => '៥',
            '6' => '៦',
            '7' => '៧',
            '8' => '៨',
            '9' => '៩',
        ]);
    }
}
