@extends('app')

@section('body')
    <style>
        .trainee-check-page {
            background: radial-gradient(circle at top, #064e3b 0%, #052e2b 34%, #020617 100%);
        }

        .trainee-check-header {
            background: linear-gradient(135deg, #0f172a, #065f46);
            color: #ffffff;
        }

        .trainee-check-submit {
            background: linear-gradient(135deg, #047857, #10b981);
            color: #ffffff;
            box-shadow: 0 18px 35px rgba(4, 120, 87, 0.35);
        }
    </style>

    <div class="min-h-screen trainee-check-page px-4 py-6 sm:px-6">
        <div class="mx-auto flex min-h-[calc(100vh-3rem)] w-full max-w-md items-center">
            <div class="w-full overflow-hidden rounded-[2rem] border border-white/10 bg-white/95 shadow-[0_30px_80px_rgba(0,0,0,0.35)] backdrop-blur">
                <div class="trainee-check-header px-5 py-6 text-white sm:px-6">
                    <p class="text-sm font-semibold text-emerald-200">ផតថលសិក្ខាកាម</p>
                    <h1 class="mt-3 text-3xl font-semibold tracking-tight">ត្រួតពិនិត្យទិន្ន័យសិក្ខាកាម</h1>
                    <p class="mt-2 text-sm leading-7 text-slate-200">
                        ប្រើប្រាស់អត្តលេខរបស់អ្នកដើម្បីចូលមើលប្រវត្តិរូបសិក្ខាកាម ស្ថានភាពពាក្យស្នើសុំ និងឯកសារភ្ជាប់។
                    </p>
                </div>

                <div class="space-y-5 px-5 py-6 sm:px-6">
                    @if (session('status'))
                        <div class="rounded-[1.4rem] border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm font-medium text-emerald-700">
                            {{ session('status') }}
                        </div>
                    @endif

                    @if ($errors->any())
                        <div class="rounded-[1.4rem] border border-rose-200 bg-rose-50 px-4 py-3 text-sm font-medium text-rose-700">
                            {{ $errors->first() }}
                        </div>
                    @endif

                    <form method="POST" action="{{ route('trainee.check.login') }}" class="space-y-4">
                        @csrf

                        <div>
                            <label for="id_number" class="mb-2 block text-sm font-semibold text-slate-900">អត្តលេខ</label>
                            <input id="id_number" name="id_number" type="text" value="{{ old('id_number') }}" class="form-input min-h-[3.35rem] bg-white" placeholder="សូមបញ្ចូលអត្តលេខ" autocomplete="off" autofocus required>
                        </div>

                        <button type="submit" class="inline-flex min-h-[3.5rem] w-full items-center justify-center trainee-check-submit rounded-[1.35rem] px-5 text-base font-semibold text-white transition hover:opacity-95">
                            ចូលមើលប្រវត្តិរូប
                        </button>
                    </form>

                    <div class="rounded-[1.5rem] border border-slate-200 bg-slate-50 px-4 py-4">
                        <p class="text-sm font-semibold text-slate-500">ត្រូវការជំនួយមែនទេ?</p>
                        <p class="mt-2 text-sm leading-6 text-slate-600">
                            ប្រសិនបើអត្តលេខរបស់អ្នកមិនត្រឹមត្រូវ ឬរកមិនឃើញទិន្នន័យ សូមទាក់ទងមកក្រុមរដ្ឋបាល ដើម្បីផ្ទៀងផ្ទាត់។
                        </p>
                    </div>

                    <div class="flex flex-col gap-2.5">
                        <a href="{{ route('portal.home') }}" class="inline-flex min-h-[3.1rem] w-full items-center justify-center gap-2 rounded-[1.25rem] border border-slate-200 bg-white px-5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                <path d="M19 12H5"></path>
                                <path d="m12 19-7-7 7-7"></path>
                            </svg>
                            ត្រឡប់ទៅទំព័រដើម
                        </a>

                        @if ($telegramContact = \App\Models\PortalContent::telegramContact())
                            <a href="{{ $telegramContact['url'] }}" target="_blank" rel="noopener noreferrer" class="inline-flex min-h-[3.1rem] w-full items-center justify-center gap-2.5 rounded-[1.25rem] border border-slate-200 bg-white px-5 text-sm font-semibold text-slate-700 transition hover:bg-slate-50">
                                <img src="{{ asset('images/telegram.png') }}" class="h-5 w-5 object-contain" alt="Telegram Logo">
                                {{ $telegramContact['label'] }}
                            </a>
                        @endif
                    </div>
                </div>
            </div>
        </div>
    </div>
@endsection
