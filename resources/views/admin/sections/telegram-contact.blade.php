@php
    $telegramEnabled = old('telegram_contact_enabled', $portalContent->telegram_contact_enabled ?? true);
    $telegramUrl = old('telegram_contact_url', $portalContent->telegram_contact_url ?: \App\Models\PortalContent::DEFAULT_TELEGRAM_CONTACT_URL);
    $telegramLabel = old('telegram_contact_label', $portalContent->telegram_contact_label ?: \App\Models\PortalContent::DEFAULT_TELEGRAM_CONTACT_LABEL);
@endphp

<section id="telegram-contact" class="max-w-3xl rounded-[1.6rem] border border-slate-200 bg-white p-5 shadow-[0_14px_30px_rgba(15,23,42,0.04)] sm:p-6">
    <div class="flex items-start gap-3">
        <img src="{{ asset('images/telegram.png') }}" class="h-10 w-10 shrink-0 object-contain" alt="Telegram">
        <div>
            <h3 class="text-lg font-semibold text-slate-950">ប៊ូតុងទំនាក់ទំនង Telegram</h3>
            <p class="mt-1 text-sm leading-6 text-slate-500">ប៊ូតុងនេះបង្ហាញនៅទំព័រ "ត្រួតពិនិត្យទិន្ន័យសិក្ខាកាម" និងទំព័រចូលបុគ្គលិក។</p>
        </div>
    </div>

    @if (session('telegram_contact_status'))
        <p class="mt-4 rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-2 text-sm font-semibold text-emerald-700">{{ session('telegram_contact_status') }}</p>
    @endif

    @if ($errors->has('telegram_contact_url') || $errors->has('telegram_contact_label'))
        <p class="mt-4 rounded-xl border border-rose-200 bg-rose-50 px-4 py-2 text-sm font-semibold text-rose-700">{{ $errors->first('telegram_contact_url') ?: $errors->first('telegram_contact_label') }}</p>
    @endif

    <form method="POST" action="{{ route('admin.portal-content.telegram-contact.update') }}" class="mt-5 space-y-4">
        @csrf
        @method('PUT')

        <label class="flex items-center gap-3 rounded-xl border border-slate-200 bg-slate-50 px-4 py-3">
            <input type="hidden" name="telegram_contact_enabled" value="0">
            <input type="checkbox" name="telegram_contact_enabled" value="1" class="h-4 w-4 rounded border-slate-300" @checked($telegramEnabled)>
            <span class="text-sm font-semibold text-slate-700">បង្ហាញប៊ូតុង Telegram</span>
        </label>

        <div>
            <label for="telegram_contact_url" class="mb-1.5 block text-sm font-semibold text-slate-700">Telegram username ឬតំណ</label>
            <input id="telegram_contact_url" name="telegram_contact_url" type="text" value="{{ $telegramUrl }}" class="form-input" placeholder="@admin ឬ https://t.me/admin" maxlength="255">
            <p class="mt-1 text-xs text-slate-500">អាចបញ្ចូល @username, t.me/username ឬតំណ https ពេញលេញ។</p>
        </div>

        <div>
            <label for="telegram_contact_label" class="mb-1.5 block text-sm font-semibold text-slate-700">អត្ថបទលើប៊ូតុង</label>
            <input id="telegram_contact_label" name="telegram_contact_label" type="text" value="{{ $telegramLabel }}" class="form-input" placeholder="{{ \App\Models\PortalContent::DEFAULT_TELEGRAM_CONTACT_LABEL }}" maxlength="255">
        </div>

        <div class="flex flex-wrap items-center gap-3">
            <button type="submit" class="inline-flex items-center justify-center rounded-xl bg-slate-950 px-5 py-2.5 text-sm font-semibold text-white transition hover:bg-slate-800">រក្សាទុក</button>
            @if ($contact = \App\Models\PortalContent::telegramContact())
                <a href="{{ $contact['url'] }}" target="_blank" rel="noopener noreferrer" class="text-sm font-semibold text-sky-700 hover:underline">សាកល្បងតំណ ({{ $contact['url'] }})</a>
            @endif
        </div>
    </form>
</section>
