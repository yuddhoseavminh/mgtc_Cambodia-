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
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PublicTraineeLookupController extends Controller
{
    public const SESSION_KEY = 'trainee_application_id';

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

        $documentRequirements = DocumentRequirement::query()
            ->where('is_active', true)
            ->ordered()
            ->get();

        $avatarDocument = $this->resolveAvatarDocument($application);

        return view('public.trainee-profile', [
            'application' => $application,
            'matchingApplications' => $matchingApplications,
            'documentRequirements' => $documentRequirements,
            'hasAvatarPhoto' => $avatarDocument !== null,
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

        $allowedIds = $this->applicationsForTrainee($sessionApplication)->pluck('id')->all();

        abort_unless(in_array($applicationDocument->application_id, $allowedIds, true), 403);

        return $sessionApplication;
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
