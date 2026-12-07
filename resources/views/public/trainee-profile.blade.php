@extends('app')

@section('body')
    @php
        /** @var \App\Models\PortalContent|null $portalContent */
        $headerLogo = $portalContent?->staff_logo_path
            ? route('portal.staff-logo-image')
            : asset('images/logo_admin.jpg');
        $headerTitle = $portalContent?->staff_title ?: 'ប្រព័ន្ធគ្រប់គ្រងការចុះឈ្មោះយោធា';
        $headerSubtitle = trim((string) ($portalContent?->staff_subtitle ?? ''));

        $genderLabels = config('military-registration.gender_labels', []);
        $provinceLabels = config('military-registration.province_labels', []);
        $familySituationLabels = config('military-registration.family_situation_labels', []);

        $statusMetaMap = [
            'Pending' => ['label' => 'រង់ចាំ', 'class' => 'bg-amber-100 text-amber-700'],
            'Reviewed' => ['label' => 'បានពិនិត្យ', 'class' => 'bg-sky-100 text-sky-700'],
            'Approved' => ['label' => 'អនុម័ត', 'class' => 'bg-emerald-100 text-emerald-700'],
            'Rejected' => ['label' => 'បដិសេធ', 'class' => 'bg-rose-100 text-rose-700'],
        ];
        $currentStatusMeta = $statusMetaMap[$application->status] ?? [
            'label' => $application->status ?: 'រង់ចាំ',
            'class' => 'bg-slate-200 text-slate-700',
        ];

        $identityFields = [
            ['label' => 'គោត្តនាម-នាម', 'value' => $application->khmer_name, 'iconName' => 'user', 'tone' => ['bg' => '#e0f2fe', 'text' => '#0369a1']],
            ['label' => 'ឈ្មោះឡាតាំង', 'value' => $application->latin_name, 'iconName' => 'signature', 'tone' => ['bg' => '#e0e7ff', 'text' => '#4338ca']],
            ['label' => 'អត្តលេខ', 'value' => $application->id_number, 'iconName' => 'id', 'tone' => ['bg' => '#ccfbf1', 'text' => '#0f766e']],
            ['label' => 'ឋានន្តរស័ក្តិ', 'value' => $application->rank?->name_kh, 'iconName' => 'rank', 'tone' => ['bg' => '#fef3c7', 'text' => '#b45309']],
            ['label' => 'ភេទ', 'value' => $genderLabels[$application->gender] ?? $application->gender, 'iconName' => 'gender', 'tone' => ['bg' => '#f3e8ff', 'text' => '#7e22ce']],
            ['label' => 'លេខទូរស័ព្ទ', 'value' => $application->phone_number, 'iconName' => 'phone', 'tone' => ['bg' => '#ffe4e6', 'text' => '#be123c']],
            ['label' => 'ថ្ងៃខែឆ្នាំកំណើត', 'value' => optional($application->date_of_birth)?->khFormat('d/m/Y'), 'iconName' => 'calendar', 'tone' => ['bg' => '#dcfce7', 'text' => '#166534']],
            ['label' => 'ថ្ងៃចូលបម្រើកងទ័ព', 'value' => optional($application->date_of_enlistment)?->khFormat('d/m/Y'), 'iconName' => 'calendar', 'tone' => ['bg' => '#dcfce7', 'text' => '#166534']],
            ['label' => 'មុខតំណែង / ភារកិច្ច', 'value' => $application->position, 'iconName' => 'briefcase', 'tone' => ['bg' => '#e0f2fe', 'text' => '#0369a1']],
            ['label' => 'កងឯកភាព', 'value' => $application->unit, 'iconName' => 'shield', 'tone' => ['bg' => '#e0e7ff', 'text' => '#4338ca']],
            ['label' => 'វគ្គសិក្សាដាក់ពាក្យ', 'value' => $application->course?->name, 'iconName' => 'book', 'tone' => ['bg' => '#fef3c7', 'text' => '#b45309']],
            ['label' => 'កម្រិតវប្បធម៌ទូទៅ', 'value' => $application->culturalLevel?->name, 'iconName' => 'book', 'tone' => ['bg' => '#f3e8ff', 'text' => '#7e22ce']],
            ['label' => 'ទីកន្លែងកំណើត', 'value' => $provinceLabels[$application->place_of_birth] ?? $application->place_of_birth, 'iconName' => 'map', 'tone' => ['bg' => '#ccfbf1', 'text' => '#0f766e']],
            ['label' => 'ស្ថានភាពគ្រួសារ', 'value' => $familySituationLabels[$application->family_situation] ?? $application->family_situation, 'iconName' => 'user', 'tone' => ['bg' => '#ffe4e6', 'text' => '#be123c']],
            ['label' => 'អាសយដ្ឋានបច្ចុប្បន្ន', 'value' => $application->current_address, 'iconName' => 'map', 'tone' => ['bg' => '#dcfce7', 'text' => '#166534']],
            ['label' => 'ថ្ងៃដាក់ស្នើ', 'value' => optional($application->submitted_at)?->khFormat('d/m/Y H:i'), 'iconName' => 'calendar', 'tone' => ['bg' => '#e0f2fe', 'text' => '#0369a1']],
        ];

        $identityFieldRows = collect($identityFields)
            ->map(fn (array $field): array => $field + [
                'isNumericValue' => in_array($field['iconName'], ['id', 'phone'], true),
            ])
            ->chunk(2)
            ->map(fn ($row) => $row->values())
            ->values();

        $avatarSeed = trim((string) ($application->latin_name ?: $application->khmer_name ?: 'T'));
        $avatarInitial = strtoupper(substr($avatarSeed, 0, 1));

        $managedDocsByRequirement = $application->applicationDocuments
            ->filter(fn ($doc) => $doc->status === \App\Models\ApplicationDocument::STATUS_HAVE && filled($doc->file_path))
            ->groupBy('document_requirement_id');

        $requirementSummaries = $documentRequirements
            ->map(function ($requirement) use ($managedDocsByRequirement) {
                $reqDocs = $managedDocsByRequirement->get($requirement->id, collect())->values();
                $isCompleted = $reqDocs->isNotEmpty();

                return [
                    'requirement' => $requirement,
                    'reqDocs' => $reqDocs,
                    'isCompleted' => $isCompleted,
                    'statusKey' => $isCompleted ? 'have' : 'missing',
                    'badge' => $isCompleted
                        ? ['label' => 'មាន ('.$reqDocs->count().')', 'class' => 'bg-emerald-100 text-emerald-700']
                        : ['label' => 'មិនមាន', 'class' => 'bg-amber-100 text-amber-700'],
                ];
            })
            ->values();

        $requiredDocumentCount = $requirementSummaries->count();
        $haveDocumentCount = $requirementSummaries->where('isCompleted', true)->count();
        $missingDocumentCount = $requirementSummaries->where('isCompleted', false)->count();

        $legacyDocs = collect(\App\Models\Application::DOCUMENT_FIELDS)
            ->keys()
            ->map(fn (string $type) => $application->document($type))
            ->filter()
            ->values();

        $formatFileSize = function (?string $path): ?string {
            if (! filled($path)) {
                return null;
            }

            try {
                $bytes = \App\Support\UploadStorage::size($path);
            } catch (\Throwable) {
                return null;
            }

            if ($bytes === null) {
                return null;
            }

            if ($bytes >= 1048576) {
                return number_format($bytes / 1048576, 1).' MB';
            }

            if ($bytes >= 1024) {
                return number_format($bytes / 1024, 1).' KB';
            }

            return $bytes.' B';
        };
    @endphp

    <style>
        .profile-shell {
            --ui-bg: #f3f6fb;
            --ui-surface: #ffffff;
            --ui-surface-soft: #f8fbff;
            --ui-border: #dbe7f5;
            --ui-radius: 12px;
            background: var(--ui-bg);
        }

        .ui-card {
            border: 1px solid var(--ui-border);
            border-radius: var(--ui-radius);
            background: var(--ui-surface);
            box-shadow: 0 2px 10px rgba(15, 23, 42, 0.05);
        }

        .profile-personal-card,
        .profile-account-card {
            border-color: #c8d6e8;
            background: #f8fbff;
            box-shadow: 0 12px 28px rgba(15, 23, 42, 0.06);
        }

        .profile-header {
            position: relative;
            overflow: hidden;
            border-bottom: 1px solid #dbe5f0;
            background:
                radial-gradient(circle at left top, rgba(16, 185, 129, 0.14), transparent 28%),
                linear-gradient(135deg, #ffffff 0%, #f8fbff 52%, #f1f6fd 100%);
        }

        .profile-header-inner {
            position: relative;
            z-index: 1;
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 16px;
        }

        .profile-header-brand {
            display: flex;
            min-width: 0;
            align-items: center;
            gap: 14px;
        }

        .profile-header-logo {
            display: grid;
            height: 56px;
            width: 56px;
            flex-shrink: 0;
            place-items: center;
            overflow: hidden;
            border: 1px solid #dbe6f2;
            border-radius: 16px;
            background: linear-gradient(180deg, #ffffff 0%, #f8fbff 100%);
            padding: 5px;
            box-shadow: 0 10px 22px rgba(15, 23, 42, 0.08);
        }

        .profile-header-logo img {
            height: 100%;
            width: 100%;
            border-radius: 12px;
            object-fit: cover;
        }

        .profile-header-kicker {
            font-size: 11px;
            font-weight: 800;
            letter-spacing: 0.14em;
            text-transform: uppercase;
            color: #047857;
        }

        .profile-header-title {
            font-size: 18px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.25;
        }

        .profile-header-subtitle {
            font-size: 12px;
            font-weight: 600;
            color: #64748b;
        }

        .logout-btn {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border-radius: 12px;
            border: 1px solid #fecdd3;
            background: #fff1f2;
            padding: 9px 14px;
            font-size: 13px;
            font-weight: 700;
            color: #be123c;
            transition: all 0.16s ease;
        }

        .logout-btn:hover {
            background: #ffe4e6;
        }

        .identity-list-mobile-compact {
            border: 1px solid #c9d3e2;
            border-radius: 18px;
            overflow: hidden;
            background: #ffffff;
        }

        .identity-grid-row {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }

        .identity-grid-row + .identity-grid-row {
            border-top: 1px solid #d7dee8;
        }

        .identity-grid-cell {
            display: flex;
            align-items: center;
            gap: 12px;
            min-height: 82px;
            padding: 14px 16px;
        }

        .identity-grid-cell + .identity-grid-cell {
            border-left: 1px solid #d7dee8;
        }

        .identity-grid-label {
            font-size: 11px;
            font-weight: 700;
            color: #475569;
        }

        .identity-grid-value {
            margin-top: 2px;
            font-size: 15px;
            font-weight: 800;
            color: #0f172a;
            line-height: 1.3;
            word-break: break-word;
        }

        .identity-grid-value.is-numeric {
            white-space: nowrap;
            word-break: normal;
            font-variant-numeric: tabular-nums;
        }

        .profile-avatar-shell {
            aspect-ratio: 1 / 1;
            border: 3px solid #a7f3d0;
            border-radius: 9999px;
            background: radial-gradient(circle at 30% 30%, #ecfdf5 0%, #d1fae5 58%, #a7f3d0 100%);
            box-shadow: 0 12px 26px rgba(4, 120, 87, 0.18);
            overflow: hidden;
        }

        .profile-avatar-shell {
            display: block;
            width: 176px;
            height: 176px;
            flex-shrink: 0;
            padding: 5px;
        }

        .profile-avatar-core {
            position: relative;
            display: block;
            width: 100%;
            height: 100%;
            border: 3px solid #ffffff;
            border-radius: 9999px;
            box-shadow: 0 4px 12px rgba(15, 23, 42, 0.14);
            overflow: hidden;
        }

        .profile-avatar-core img {
            position: absolute;
            inset: 0;
            width: 100%;
            height: 100%;
            border-radius: 9999px;
            object-fit: cover;
            object-position: center top;
        }

        @media (min-width: 768px) {
            .profile-avatar-shell {
                width: 208px;
                height: 208px;
            }
        }

        .profile-details-box {
            border: 1px solid #dbe6f2;
            border-radius: 22px;
            background: linear-gradient(180deg, rgba(255, 255, 255, 0.98) 0%, rgba(248, 251, 255, 0.96) 100%);
            box-shadow: 0 14px 28px rgba(15, 23, 42, 0.07);
            padding: 18px;
        }

        .profile-id-chip {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            border: 1px solid #a7f3d0;
            border-radius: 9999px;
            background: linear-gradient(135deg, #ecfdf5 0%, #d1fae5 100%);
            padding: 6px 14px;
            font-size: 13px;
            font-weight: 900;
            letter-spacing: 0.1em;
            color: #047857;
        }

        .profile-name-kh {
            font-size: 24px;
            line-height: 1.2;
            font-weight: 800;
            margin-top: 10px;
            color: #0f172a;
        }

        .profile-name-latin {
            margin-top: 4px;
            font-size: 16px;
            font-weight: 700;
            color: #334155;
        }

        .profile-meta-list {
            margin-top: 14px;
            display: grid;
            gap: 8px;
        }

        .profile-meta-pill {
            display: block;
            border: 1px solid #d9e4ef;
            border-radius: 16px;
            background: #ffffff;
            padding: 9px 12px;
        }

        .profile-meta-label {
            display: block;
            font-size: 10px;
            font-weight: 700;
            color: #64748b;
        }

        .profile-meta-value {
            font-size: 14px;
            font-weight: 800;
            color: #0f172a;
        }

        .profile-account-status {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            border-radius: 999px;
            padding: 7px 18px;
            font-size: 14px;
            font-weight: 700;
        }

        .doc-panel {
            border-color: #cfe0f3;
            background: linear-gradient(180deg, #fbfdff 0%, #f4f8ff 100%);
        }

        .doc-requirement-card {
            border: 1px solid #d4e2f1;
            border-radius: 14px;
            background: #f8fbff;
            box-shadow: 0 6px 16px rgba(15, 23, 42, 0.05);
        }

        .doc-upload-zone {
            border: 1px dashed #c7d7ea;
            border-radius: 12px;
            background: rgba(255, 255, 255, 0.9);
            padding: 10px;
        }

        .filter-chip {
            border: 1px solid #cbd5e1;
            border-radius: 999px;
            background: #fff;
            color: #475569;
            transition: all 0.18s ease;
        }

        .filter-chip[data-active='true'] {
            border-color: #047857;
            background: #ecfdf5;
            color: #047857;
        }

        .file-row {
            border: 1px solid #dbe5f1;
            border-radius: 10px;
            background: #fff;
        }

        .btn-action {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            height: 26px;
            border-radius: 8px;
            padding: 0 10px;
            font-size: 11px;
            font-weight: 600;
            border: 1px solid transparent;
            white-space: nowrap;
        }

        .btn-outline {
            border-color: #cbd5e1;
            background: #fff;
            color: #334155;
        }

        .doc-upload-input {
            position: absolute;
            width: 1px;
            height: 1px;
            opacity: 0;
            overflow: hidden;
            pointer-events: none;
        }

        .doc-upload-btn {
            display: flex;
            width: 100%;
            min-height: 40px;
            align-items: center;
            justify-content: center;
            gap: 8px;
            border: 1px solid #a7f3d0;
            border-radius: 10px;
            background: #ecfdf5;
            padding: 8px 12px;
            font-size: 13px;
            font-weight: 700;
            color: #047857;
            cursor: pointer;
            transition: background 0.16s ease;
        }

        .doc-upload-btn:hover {
            background: #d1fae5;
        }

        .doc-upload-btn[data-busy='true'] {
            cursor: wait;
            opacity: 0.7;
        }

        .doc-upload-hint {
            margin-top: 6px;
            text-align: center;
            font-size: 10px;
            font-weight: 600;
            color: #64748b;
        }

        .upload-confirm {
            position: fixed;
            inset: 0;
            z-index: 70;
            display: none;
            align-items: center;
            justify-content: center;
            padding: 16px;
        }

        .upload-confirm.is-open {
            display: flex;
        }

        .upload-confirm-backdrop {
            position: absolute;
            inset: 0;
            background: rgba(15, 23, 42, 0.5);
            backdrop-filter: blur(3px);
        }

        .upload-confirm-panel {
            position: relative;
            width: 100%;
            max-width: 420px;
            max-height: calc(100vh - 32px);
            overflow-y: auto;
            border-radius: 20px;
            background: #ffffff;
            padding: 22px 20px 18px;
            text-align: center;
            box-shadow: 0 24px 60px rgba(15, 23, 42, 0.3);
        }

        .upload-confirm-icon {
            display: grid;
            width: 52px;
            height: 52px;
            margin: 0 auto;
            place-items: center;
            border-radius: 9999px;
            background: #ecfdf5;
            color: #047857;
        }

        .upload-confirm-heading {
            margin-top: 12px;
            font-size: 16px;
            font-weight: 800;
            line-height: 1.5;
            color: #0f172a;
        }

        .upload-confirm-sub {
            margin-top: 4px;
            font-size: 13px;
            font-weight: 600;
            color: #475569;
        }

        .upload-confirm-list {
            margin: 14px 0 0;
            padding: 0;
            list-style: none;
            display: grid;
            gap: 6px;
            text-align: left;
        }

        .upload-confirm-list li {
            display: flex;
            align-items: center;
            justify-content: space-between;
            gap: 10px;
            border: 1px solid #dbe5f1;
            border-radius: 10px;
            background: #f8fbff;
            padding: 8px 10px;
        }

        .upload-confirm-file-name {
            min-width: 0;
            overflow: hidden;
            text-overflow: ellipsis;
            white-space: nowrap;
            font-size: 12px;
            font-weight: 700;
            color: #334155;
        }

        .upload-confirm-file-size {
            flex-shrink: 0;
            font-size: 11px;
            font-weight: 600;
            color: #64748b;
        }

        .upload-confirm-actions {
            display: grid;
            grid-template-columns: 1fr 1fr;
            gap: 10px;
            margin-top: 18px;
        }

        .upload-confirm-btn {
            min-height: 44px;
            border-radius: 12px;
            padding: 0 12px;
            font-size: 14px;
            font-weight: 700;
            cursor: pointer;
        }

        .upload-confirm-btn-cancel {
            border: 1px solid #cbd5e1;
            background: #ffffff;
            color: #334155;
        }

        .upload-confirm-btn-ok {
            border: 1px solid #047857;
            background: linear-gradient(135deg, #047857, #10b981);
            color: #ffffff;
        }

        .doc-alert {
            border-radius: 12px;
            padding: 10px 14px;
            font-size: 13px;
            font-weight: 600;
        }

        .doc-alert-success {
            border: 1px solid #a7f3d0;
            background: #ecfdf5;
            color: #047857;
        }

        .doc-alert-error {
            border: 1px solid #fecdd3;
            background: #fff1f2;
            color: #be123c;
        }

        .btn-soft {
            border-color: #bfdbfe;
            background: #eff6ff;
            color: #1d4ed8;
        }

        /* Fallbacks for utilities only used on this page, so it renders even with an older CSS build. */
        .profile-shell .p-3\.5 { padding: 0.875rem; }
        .profile-shell .bg-sky-50\/90 { background-color: rgba(240, 249, 255, 0.9); }
        .profile-shell .tracking-\[0\.12em\] { letter-spacing: 0.12em; }

        @media (min-width: 768px) {
            .profile-shell .md\:h-40 { height: 10rem; }
            .profile-shell .md\:w-40 { width: 10rem; }
            .profile-shell .md\:px-5 { padding-left: 1.25rem; padding-right: 1.25rem; }
            .profile-shell .md\:py-4 { padding-top: 1rem; padding-bottom: 1rem; }
            .profile-shell .md\:text-lg { font-size: 1.125rem; line-height: 1.75rem; }
        }

        @media (max-width: 767px) {
            .identity-grid-row {
                grid-template-columns: 1fr;
            }

            .identity-grid-cell + .identity-grid-cell {
                border-left: 0;
                border-top: 1px solid #d7dee8;
            }
        }
    </style>

    <div class="profile-shell min-h-screen py-5 text-slate-900 md:py-8">
        <div class="mx-auto w-full max-w-6xl px-2 md:px-6">
            <div class="w-full overflow-hidden rounded-xl border border-slate-200 bg-slate-50 shadow-sm">
                <header class="profile-header px-3 py-3 md:px-5 md:py-4">
                    <div class="profile-header-inner">
                        <div class="profile-header-brand">
                            <div class="profile-header-logo">
                                <img src="{{ $headerLogo }}" alt="និមិត្តសញ្ញា">
                            </div>
                            <div class="min-w-0">
                                <p class="profile-header-kicker">ប្រវត្តិរូបសិក្ខាកាម</p>
                                <p class="profile-header-title truncate">{{ $headerTitle }}</p>
                                @if ($headerSubtitle !== '')
                                    <p class="profile-header-subtitle truncate">{{ $headerSubtitle }}</p>
                                @endif
                            </div>
                        </div>

                        <div class="flex shrink-0 items-center gap-2">
                            <form method="POST" action="{{ route('trainee.logout') }}">
                                @csrf
                                <button type="submit" class="logout-btn">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="14" height="14" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9 21H5a2 2 0 0 1-2-2V5a2 2 0 0 1 2-2h4"></path>
                                        <polyline points="16 17 21 12 16 7"></polyline>
                                        <line x1="21" y1="12" x2="9" y2="12"></line>
                                    </svg>
                                    ចាកចេញ
                                </button>
                            </form>
                        </div>
                    </div>
                </header>

                <main class="space-y-5 p-3 pb-6 sm:p-4 md:p-5">
                    @if ($matchingApplications->count() > 1)
                        <section class="ui-card flex flex-wrap items-center justify-between gap-3 px-4 py-3">
                            <p class="text-xs font-bold text-slate-600">ពាក្យស្នើសុំរបស់អត្តលេខនេះ ({{ $matchingApplications->count() }})៖</p>
                            <div class="flex flex-wrap gap-2">
                                @foreach ($matchingApplications as $item)
                                    <a
                                        href="{{ route('trainee.profile.show', ['application' => $item->id]) }}"
                                        class="rounded-full border px-3 py-1 text-xs font-semibold transition {{ $item->id === $application->id ? 'border-emerald-600 bg-emerald-50 text-emerald-700' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50' }}"
                                    >
                                        {{ $item->course?->name ?: 'ពាក្យស្នើសុំ #'.$item->id }}
                                    </a>
                                @endforeach
                            </div>
                        </section>
                    @endif

                    <section>
                        <article class="ui-card profile-personal-card flex flex-col p-4 md:p-6">
                            <h2 class="px-1 text-base font-black tracking-[0.02em] text-slate-800 md:text-lg">ព័ត៌មានផ្ទាល់ខ្លួនសិក្ខាកាម</h2>

                            <div class="profile-summary mx-auto mt-4 flex w-full max-w-xl flex-col items-center">
                                <div class="profile-avatar-shell rounded-full">
                                    <div class="profile-avatar-core rounded-full bg-slate-100">
                                        @if ($hasAvatarPhoto)
                                            <img src="{{ route('trainee.profile.avatar', ['v' => $avatarVersion]) }}" alt="រូបសិក្ខាកាម">
                                        @else
                                            <div class="flex h-full w-full items-center justify-center rounded-full text-5xl font-black text-emerald-700">{{ $avatarInitial }}</div>
                                        @endif
                                    </div>
                                </div>

                                <div class="profile-details-box mt-4 w-full text-center">
                                    <p class="profile-id-chip">{{ $application->id_number ?: '---' }}</p>
                                    <p class="profile-name-kh">{{ $application->khmer_name ?: '-' }}</p>
                                    <p class="profile-name-latin">{{ $application->latin_name ?: '-' }}</p>

                                    <div class="profile-meta-list">
                                        <div class="profile-meta-pill">
                                            <span class="profile-meta-label">វគ្គសិក្សា</span>
                                            <span class="profile-meta-value">{{ $application->course?->name ?: '-' }}</span>
                                        </div>
                                        <div class="profile-meta-pill">
                                            <span class="profile-meta-label">កងឯកភាព</span>
                                            <span class="profile-meta-value">{{ $application->unit ?: '-' }}</span>
                                        </div>
                                        <div class="profile-meta-pill">
                                            <span class="profile-meta-label">ឋានន្តរស័ក្តិ</span>
                                            <span class="profile-meta-value">{{ $application->rank?->name_kh ?: '-' }}</span>
                                        </div>
                                    </div>
                                </div>

                                <span class="profile-account-status mt-4 {{ $currentStatusMeta['class'] }}">
                                    <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4">
                                        <polyline points="20 6 9 17 4 12"></polyline>
                                    </svg>
                                    ស្ថានភាព៖ {{ $currentStatusMeta['label'] }}
                                </span>

                                @if (filled(trim((string) $application->admin_notes)))
                                    <div class="mt-4 w-full rounded-2xl border border-sky-200 bg-sky-50/90 px-4 py-3 text-left">
                                        <p class="text-[11px] font-bold uppercase tracking-[0.12em] text-sky-700">កំណត់ចំណាំពីក្រុមរដ្ឋបាល</p>
                                        <p class="mt-1 whitespace-pre-line text-sm leading-6 text-slate-700">{{ $application->admin_notes }}</p>
                                    </div>
                                @endif
                            </div>

                            <div class="identity-list-mobile-compact mt-5">
                                @foreach ($identityFieldRows as $row)
                                    <div class="identity-grid-row">
                                        @for ($cell = 0; $cell < 2; $cell++)
                                            @php
                                                $field = $row->get($cell);
                                            @endphp
                                            <div class="identity-grid-cell">
                                                @if ($field)
                                                    <div class="grid h-10 w-10 shrink-0 place-items-center rounded-xl" style="{{ "background-color: {$field['tone']['bg']}; color: {$field['tone']['text']};" }}">
                                                        @if ($field['iconName'] === 'user')
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <path d="M20 21a8 8 0 1 0-16 0"></path>
                                                                <circle cx="12" cy="7" r="4"></circle>
                                                            </svg>
                                                        @elseif ($field['iconName'] === 'signature')
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <rect x="3" y="5" width="18" height="14" rx="2"></rect>
                                                                <path d="M7 10h10M7 14h6"></path>
                                                            </svg>
                                                        @elseif ($field['iconName'] === 'id')
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <rect x="3" y="6" width="18" height="12" rx="2"></rect>
                                                                <circle cx="8" cy="12" r="2"></circle>
                                                                <path d="M13 10h5M13 14h5"></path>
                                                            </svg>
                                                        @elseif ($field['iconName'] === 'rank')
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <path d="m12 3 2.8 5.7 6.2.9-4.5 4.4 1.1 6.2L12 17.3 6.4 20.2l1.1-6.2L3 9.6l6.2-.9Z"></path>
                                                            </svg>
                                                        @elseif ($field['iconName'] === 'gender')
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <circle cx="10" cy="14" r="5"></circle>
                                                                <path d="M14 10l6-6M16 4h4v4"></path>
                                                            </svg>
                                                        @elseif ($field['iconName'] === 'phone')
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <path d="M22 16.9v3a2 2 0 0 1-2.2 2A19.8 19.8 0 0 1 11.2 19a19.3 19.3 0 0 1-6-6 19.8 19.8 0 0 1-2.9-8.7A2 2 0 0 1 4.2 2h3a2 2 0 0 1 2 1.7c.1.9.3 1.8.6 2.7a2 2 0 0 1-.5 2L8 9.8a16 16 0 0 0 6.2 6.2l1.4-1.3a2 2 0 0 1 2-.5c.9.3 1.8.5 2.7.6a2 2 0 0 1 1.7 2Z"></path>
                                                            </svg>
                                                        @elseif ($field['iconName'] === 'book')
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <path d="M4 19.5A2.5 2.5 0 0 1 6.5 17H20"></path>
                                                                <path d="M6.5 2H20v20H6.5A2.5 2.5 0 0 1 4 19.5v-15A2.5 2.5 0 0 1 6.5 2Z"></path>
                                                            </svg>
                                                        @elseif ($field['iconName'] === 'shield')
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <path d="M12 22s8-4 8-10V5l-8-3-8 3v7c0 6 8 10 8 10Z"></path>
                                                            </svg>
                                                        @elseif ($field['iconName'] === 'briefcase')
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <rect x="2" y="7" width="20" height="14" rx="2"></rect>
                                                                <path d="M16 7V5a2 2 0 0 0-2-2h-4a2 2 0 0 0-2 2v2"></path>
                                                            </svg>
                                                        @elseif ($field['iconName'] === 'map')
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <path d="M20 10c0 6-8 12-8 12s-8-6-8-12a8 8 0 0 1 16 0Z"></path>
                                                                <circle cx="12" cy="10" r="3"></circle>
                                                            </svg>
                                                        @else
                                                            <svg xmlns="http://www.w3.org/2000/svg" width="20" height="20" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                                                                <path d="M8 2v4"></path>
                                                                <path d="M16 2v4"></path>
                                                                <rect x="3" y="4" width="18" height="18" rx="2"></rect>
                                                                <path d="M3 10h18"></path>
                                                            </svg>
                                                        @endif
                                                    </div>
                                                    <div class="min-w-0 flex-1">
                                                        <p class="identity-grid-label">{{ $field['label'] }}</p>
                                                        <p class="identity-grid-value {{ $field['isNumericValue'] ? 'is-numeric' : '' }}">{{ filled($field['value']) ? $field['value'] : '-' }}</p>
                                                    </div>
                                                @endif
                                            </div>
                                        @endfor
                                    </div>
                                @endforeach
                            </div>
                        </article>
                    </section>

                    <section id="documents" class="ui-card doc-panel p-4 md:p-5">
                        <div class="mb-4 flex flex-col gap-3 sm:flex-row sm:items-start sm:justify-between">
                            <div>
                                <h3 class="text-sm font-bold text-slate-800 md:text-base">ឯកសារភ្ជាប់របស់សិក្ខាកាម</h3>
                                <p class="mt-0.5 text-xs font-medium text-slate-500">ពិនិត្យស្ថានភាពឯកសារដែលបានបញ្ចូលក្នុងប្រព័ន្ធចុះឈ្មោះ។</p>
                            </div>
                        </div>

                        @if (session('document_status'))
                            <div class="doc-alert doc-alert-success mb-4">{{ session('document_status') }}</div>
                        @endif

                        @if ($errors->has('document_files') || $errors->has('document_files.*'))
                            <div class="doc-alert doc-alert-error mb-4">
                                {{ $errors->first('document_files') ?: collect($errors->get('document_files.*'))->flatten()->first() }}
                            </div>
                        @endif

                        <div class="mb-4 flex flex-wrap items-center gap-2">
                            <button type="button" class="filter-chip px-3 py-1.5 text-xs font-semibold" data-doc-filter data-filter-value="all" data-active="true">
                                ទាំងអស់ ({{ $requiredDocumentCount }})
                            </button>
                            <button type="button" class="filter-chip px-3 py-1.5 text-xs font-semibold" data-doc-filter data-filter-value="have" data-active="false">
                                មាន ({{ $haveDocumentCount }})
                            </button>
                            <button type="button" class="filter-chip px-3 py-1.5 text-xs font-semibold" data-doc-filter data-filter-value="missing" data-active="false">
                                មិនមាន ({{ $missingDocumentCount }})
                            </button>
                            <p class="ml-auto text-xs font-semibold text-slate-500">បង្ហាញ <span data-doc-visible-count>{{ $requiredDocumentCount }}</span> / {{ $requiredDocumentCount }}</p>
                        </div>

                        @if ($requirementSummaries->isNotEmpty())
                            <div class="grid grid-cols-1 gap-3 md:grid-cols-2">
                                @foreach ($requirementSummaries as $summary)
                                    @php
                                        $requirement = $summary['requirement'];
                                        $reqDocs = $summary['reqDocs'];
                                        $badge = $summary['badge'];
                                    @endphp
                                    <article class="doc-requirement-card p-3.5" data-doc-card data-doc-status="{{ $summary['statusKey'] }}">
                                        <div class="flex items-start justify-between gap-2">
                                            <p class="text-sm font-bold leading-relaxed text-slate-800">{{ $requirement->name_kh ?: $requirement->name_en }}</p>
                                            <span class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-bold {{ $badge['class'] }}">
                                                {{ $badge['label'] }}
                                            </span>
                                        </div>

                                        <div class="doc-upload-zone mt-3 space-y-2">
                                            @if ($reqDocs->isNotEmpty())
                                                @foreach ($reqDocs as $doc)
                                                    @php
                                                        $fileName = $doc->original_name ?: basename((string) $doc->file_path);
                                                        $extension = strtolower(pathinfo($fileName, PATHINFO_EXTENSION));
                                                        $typeCode = strtoupper($extension !== '' ? $extension : 'file');
                                                        $typeCode = strlen($typeCode) > 4 ? substr($typeCode, 0, 4) : $typeCode;
                                                        $sizeText = $formatFileSize($doc->file_path) ?: '--';
                                                        $fileExists = \App\Support\UploadStorage::exists($doc->file_path);
                                                    @endphp
                                                    <div class="file-row px-2.5 py-2">
                                                        <div class="flex items-center gap-2.5">
                                                            <div class="grid h-8 w-8 shrink-0 place-items-center rounded-md border border-slate-200 bg-slate-50 text-[9px] font-bold uppercase text-slate-500">
                                                                {{ $typeCode }}
                                                            </div>
                                                            <div class="min-w-0 flex-1">
                                                                <p class="truncate text-xs font-semibold text-slate-700">{{ $fileName }}</p>
                                                                <p class="text-[10px] font-medium text-slate-500">{{ $sizeText }}</p>
                                                            </div>
                                                            @if ($fileExists)
                                                                <div class="flex shrink-0 items-center gap-1.5">
                                                                    <button
                                                                        type="button"
                                                                        class="btn-action btn-outline"
                                                                        data-doc-preview-open
                                                                        data-doc-preview-url="{{ route('trainee.profile.documents.show', $doc) }}"
                                                                        data-doc-preview-name="{{ $fileName }}"
                                                                    >
                                                                        មើល
                                                                    </button>
                                                                    <a href="{{ route('trainee.profile.documents.download', $doc) }}" class="btn-action btn-soft">ទាញយក</a>
                                                                </div>
                                                            @endif
                                                        </div>
                                                    </div>
                                                @endforeach
                                            @else
                                                <div class="rounded-lg border border-dashed border-slate-300 bg-slate-50 px-3 py-4 text-center">
                                                    <p class="text-xs font-semibold text-slate-600">មិនទាន់មានឯកសារបញ្ចូល</p>
                                                </div>
                                            @endif
                                        </div>

                                        @if ($requirement->is_active)
                                        <form method="POST" action="{{ route('trainee.profile.documents.store', $requirement) }}" enctype="multipart/form-data" class="mt-3" data-doc-upload-form data-doc-upload-name="{{ $requirement->name_kh ?: $requirement->name_en }}">
                                            @csrf
                                            <input type="file" name="document_files[]" id="doc-upload-{{ $requirement->id }}" class="doc-upload-input" accept=".pdf,.jpg,.jpeg,.png,.webp,.gif,.heic,.heif,.doc,.docx,image/*,application/pdf" multiple data-doc-upload-input>
                                            <label for="doc-upload-{{ $requirement->id }}" class="doc-upload-btn" data-doc-upload-label>
                                                <svg xmlns="http://www.w3.org/2000/svg" width="15" height="15" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                                                    <polyline points="17 8 12 3 7 8"></polyline>
                                                    <line x1="12" y1="3" x2="12" y2="15"></line>
                                                </svg>
                                                <span data-doc-upload-text>{{ $summary['isCompleted'] ? 'បញ្ចូលឯកសារបន្ថែម' : 'បញ្ចូលឯកសារ' }}</span>
                                            </label>
                                            <p class="doc-upload-hint">PDF, រូបភាព ឬ Word · មិនលើស 15 MB ក្នុងមួយឯកសារ</p>
                                        </form>
                                        @endif
                                    </article>
                                @endforeach
                            </div>
                        @endif

                        @if ($legacyDocs->isNotEmpty())
                            <div class="mt-4 rounded-xl border border-slate-200 bg-white p-3.5">
                                <p class="mb-2 text-xs font-bold text-slate-600">ឯកសារផ្សេងៗ</p>
                                <div class="grid gap-2 md:grid-cols-2">
                                    @foreach ($legacyDocs as $legacyDoc)
                                        <div class="file-row px-3 py-2">
                                            <p class="text-xs font-bold text-slate-800">{{ $legacyDoc['label'] }}</p>
                                            <p class="truncate text-xs text-slate-500">{{ $legacyDoc['name'] ?: basename((string) $legacyDoc['path']) }}</p>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </section>
                </main>
            </div>
        </div>
    </div>

    <div class="upload-confirm" data-upload-confirm role="dialog" aria-modal="true" aria-labelledby="upload-confirm-heading" aria-hidden="true">
        <div class="upload-confirm-backdrop" data-upload-confirm-cancel></div>
        <div class="upload-confirm-panel">
            <div class="upload-confirm-icon" aria-hidden="true">
                <svg xmlns="http://www.w3.org/2000/svg" width="26" height="26" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M21 15v4a2 2 0 0 1-2 2H5a2 2 0 0 1-2-2v-4"></path>
                    <polyline points="17 8 12 3 7 8"></polyline>
                    <line x1="12" y1="3" x2="12" y2="15"></line>
                </svg>
            </div>
            <p id="upload-confirm-heading" class="upload-confirm-heading">តើអ្នកប្រាកដថាចង់បញ្ចូលឯកសារនេះមែនទេ?</p>
            <p class="upload-confirm-sub">សម្រាប់៖ <span data-upload-confirm-title></span></p>
            <ul class="upload-confirm-list" data-upload-confirm-list></ul>
            <div class="upload-confirm-actions">
                <button type="button" class="upload-confirm-btn upload-confirm-btn-cancel" data-upload-confirm-cancel>បោះបង់</button>
                <button type="button" class="upload-confirm-btn upload-confirm-btn-ok" data-upload-confirm-ok>បញ្ជាក់</button>
            </div>
        </div>
    </div>

    <div class="fixed inset-0 z-[60] hidden items-center justify-center bg-slate-900/45 p-4 backdrop-blur-[3px]" data-preview-modal aria-hidden="true">
        <div class="absolute inset-0" data-preview-close></div>
        <div class="relative z-10 w-full max-w-5xl overflow-hidden rounded-2xl border border-slate-200 bg-white shadow-2xl">
            <div class="flex items-center justify-between gap-3 border-b border-slate-200 bg-slate-50 px-4 py-3">
                <div class="min-w-0">
                    <p class="text-[10px] font-semibold uppercase tracking-[0.08em] text-slate-500">មើលឯកសារ</p>
                    <p class="truncate text-sm font-bold text-slate-700" data-preview-title>ឯកសារ</p>
                </div>
                <div class="flex items-center gap-2">
                    <a href="#" target="_blank" rel="noopener" class="inline-flex items-center gap-1 rounded-md border border-slate-300 bg-white px-2.5 py-1.5 text-xs font-semibold text-slate-600 transition hover:bg-slate-100" data-preview-open-external>
                        បើកផ្ទាំងថ្មី
                    </a>
                    <button type="button" class="grid h-8 w-8 place-items-center rounded-md border border-slate-300 bg-white text-slate-500 transition hover:bg-slate-100" data-preview-close aria-label="បិទ">
                        <svg xmlns="http://www.w3.org/2000/svg" width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <line x1="18" y1="6" x2="6" y2="18"></line>
                            <line x1="6" y1="6" x2="18" y2="18"></line>
                        </svg>
                    </button>
                </div>
            </div>
            <div class="h-[72vh] bg-slate-100 p-2">
                <div class="h-full w-full overflow-hidden rounded-lg border border-slate-200 bg-white">
                    <img src="" alt="" class="hidden h-full w-full bg-slate-50 object-contain" loading="lazy" data-preview-image>
                    <iframe src="about:blank" class="h-full w-full border-0" loading="lazy" data-preview-frame></iframe>
                </div>
            </div>
        </div>
    </div>

    <script>
        (() => {
            const filterButtons = Array.from(document.querySelectorAll('[data-doc-filter]'));
            const docCards = Array.from(document.querySelectorAll('[data-doc-card]'));
            const visibleCountEl = document.querySelector('[data-doc-visible-count]');

            filterButtons.forEach((button) => {
                button.addEventListener('click', () => {
                    const value = button.dataset.filterValue || 'all';
                    filterButtons.forEach((btn) => {
                        btn.dataset.active = btn === button ? 'true' : 'false';
                    });

                    let visibleCount = 0;
                    docCards.forEach((card) => {
                        const matches = value === 'all' || card.dataset.docStatus === value;
                        card.classList.toggle('hidden', !matches);
                        if (matches) {
                            visibleCount++;
                        }
                    });

                    if (visibleCountEl) {
                        visibleCountEl.textContent = String(visibleCount);
                    }
                });
            });

            const confirmModal = document.querySelector('[data-upload-confirm]');
            const confirmTitle = document.querySelector('[data-upload-confirm-title]');
            const confirmList = document.querySelector('[data-upload-confirm-list]');
            const confirmOk = document.querySelector('[data-upload-confirm-ok]');
            let pendingUpload = null;

            const formatSize = (bytes) => {
                if (bytes >= 1048576) {
                    return (bytes / 1048576).toFixed(1) + ' MB';
                }
                if (bytes >= 1024) {
                    return (bytes / 1024).toFixed(1) + ' KB';
                }
                return bytes + ' B';
            };

            const closeConfirm = (cancelled) => {
                if (!confirmModal) {
                    return;
                }
                confirmModal.classList.remove('is-open');
                confirmModal.setAttribute('aria-hidden', 'true');
                if (cancelled && pendingUpload) {
                    // Clear the selection so picking the same file again still triggers "change".
                    pendingUpload.input.value = '';
                }
                pendingUpload = null;
            };

            const openConfirm = (upload) => {
                pendingUpload = upload;
                const files = Array.from(upload.input.files);

                if (confirmTitle) {
                    confirmTitle.textContent = upload.name;
                }
                if (confirmList) {
                    confirmList.replaceChildren(...files.map((file) => {
                        const item = document.createElement('li');
                        const name = document.createElement('span');
                        const size = document.createElement('span');
                        name.className = 'upload-confirm-file-name';
                        size.className = 'upload-confirm-file-size';
                        name.textContent = file.name;
                        size.textContent = formatSize(file.size);
                        item.append(name, size);
                        return item;
                    }));
                }
                if (confirmOk) {
                    confirmOk.textContent = 'បញ្ជាក់ បញ្ចូល ' + files.length + ' ឯកសារ';
                }

                confirmModal.classList.add('is-open');
                confirmModal.setAttribute('aria-hidden', 'false');
                confirmOk?.focus();
            };

            document.querySelectorAll('[data-upload-confirm-cancel]').forEach((el) => {
                el.addEventListener('click', () => closeConfirm(true));
            });

            confirmOk?.addEventListener('click', () => {
                if (!pendingUpload) {
                    return;
                }
                const { form, input, label, text } = pendingUpload;
                const count = input.files.length;
                closeConfirm(false);

                if (label) {
                    label.dataset.busy = 'true';
                }
                if (text) {
                    text.textContent = 'កំពុងបញ្ចូល ' + count + ' ឯកសារ...';
                }
                form.submit();
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && confirmModal?.classList.contains('is-open')) {
                    closeConfirm(true);
                }
            });

            document.querySelectorAll('[data-doc-upload-form]').forEach((form) => {
                const input = form.querySelector('[data-doc-upload-input]');
                const label = form.querySelector('[data-doc-upload-label]');
                const text = form.querySelector('[data-doc-upload-text]');
                const defaultText = text ? text.textContent : '';

                input?.addEventListener('change', () => {
                    if (!input.files || input.files.length === 0) {
                        return;
                    }

                    const tooLarge = Array.from(input.files).find((file) => file.size > 15 * 1024 * 1024);
                    if (tooLarge) {
                        input.value = '';
                        if (text) {
                            text.textContent = 'ឯកសារ "' + tooLarge.name + '" ធំជាង 15 MB';
                        }
                        return;
                    }

                    if (text) {
                        text.textContent = defaultText;
                    }

                    if (!confirmModal) {
                        form.submit();
                        return;
                    }

                    openConfirm({ form, input, label, text, name: form.dataset.docUploadName || 'ឯកសារ' });
                });
            });

            const previewModal = document.querySelector('[data-preview-modal]');
            const previewTitle = document.querySelector('[data-preview-title]');
            const previewImage = document.querySelector('[data-preview-image]');
            const previewFrame = document.querySelector('[data-preview-frame]');
            const previewExternal = document.querySelector('[data-preview-open-external]');

            if (!previewModal) {
                return;
            }

            const closePreview = () => {
                previewModal.classList.add('hidden');
                previewModal.classList.remove('flex');
                previewModal.setAttribute('aria-hidden', 'true');
                if (previewImage) {
                    previewImage.src = '';
                    previewImage.classList.add('hidden');
                }
                if (previewFrame) {
                    previewFrame.src = 'about:blank';
                    previewFrame.classList.remove('hidden');
                }
            };

            document.querySelectorAll('[data-doc-preview-open]').forEach((trigger) => {
                trigger.addEventListener('click', () => {
                    const url = trigger.dataset.docPreviewUrl || '';
                    const name = trigger.dataset.docPreviewName || 'ឯកសារ';
                    const isImage = /\.(png|jpe?g|gif|webp|bmp)$/i.test(name);

                    if (previewTitle) {
                        previewTitle.textContent = name;
                    }
                    if (previewExternal) {
                        previewExternal.href = url;
                    }

                    if (isImage && previewImage && previewFrame) {
                        previewFrame.classList.add('hidden');
                        previewFrame.src = 'about:blank';
                        previewImage.src = url;
                        previewImage.alt = name;
                        previewImage.classList.remove('hidden');
                    } else if (previewFrame && previewImage) {
                        previewImage.classList.add('hidden');
                        previewImage.src = '';
                        previewFrame.src = url;
                        previewFrame.classList.remove('hidden');
                    }

                    previewModal.classList.remove('hidden');
                    previewModal.classList.add('flex');
                    previewModal.setAttribute('aria-hidden', 'false');
                });
            });

            document.querySelectorAll('[data-preview-close]').forEach((el) => {
                el.addEventListener('click', closePreview);
            });

            document.addEventListener('keydown', (event) => {
                if (event.key === 'Escape' && !previewModal.classList.contains('hidden')) {
                    closePreview();
                }
            });
        })();
    </script>
@endsection
