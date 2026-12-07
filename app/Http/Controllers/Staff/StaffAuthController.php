<?php

namespace App\Http\Controllers\Staff;

use App\Http\Controllers\Controller;
use App\Models\TeamStaff;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class StaffAuthController extends Controller
{
    public function create(Request $request): Response|RedirectResponse
    {
        if (Auth::guard('staff')->check()) {
            return redirect()->route('staff.profile.show');
        }

        return response()
            ->view('staff.login')
            ->header('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0')
            ->header('Pragma', 'no-cache');
    }

    public function store(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'id_number' => ['required', 'string'],
        ], [
            'id_number.required' => 'សូមបញ្ចូលអត្តលេខ។',
        ]);

        $idNumber = preg_replace('/\s+/', ' ', trim($credentials['id_number'])) ?? '';
        $variants = $this->idNumberVariants($idNumber);

        $staff = $variants === []
            ? null
            : TeamStaff::query()
                ->where(function ($query) use ($variants): void {
                    foreach ($variants as $variant) {
                        $query->orWhereRaw('LOWER(TRIM(id_number)) = ?', [$variant]);
                    }
                })
                ->first();

        if (! $staff) {
            throw ValidationException::withMessages([
                'id_number' => 'អត្តលេខមិនត្រឹមត្រូវទេ។',
            ]);
        }

        Auth::guard('staff')->login($staff);

        $request->session()->regenerate();

        $staff = $request->user('staff');

        if (! $staff?->is_active) {
            Auth::guard('staff')->logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            throw ValidationException::withMessages([
                'id_number' => 'គណនីបុគ្គលិកនេះត្រូវបានផ្អាកដំណើរការ។',
            ]);
        }

        $staff->forceFill([
            'last_login_at' => now(),
        ])->save();

        return redirect()->route('staff.profile.show');
    }

    public function destroy(Request $request): RedirectResponse
    {
        Auth::guard('staff')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('staff.login')
            ->with('status', 'You have been logged out.');
    }

    /**
     * @return list<string>
     */
    private function idNumberVariants(string $idNumber): array
    {
        return collect([
            $idNumber,
            $this->convertLocalizedDigits($idNumber),
            $this->convertAsciiDigitsToKhmer($idNumber),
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
