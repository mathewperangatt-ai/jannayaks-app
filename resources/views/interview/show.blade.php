@extends('layouts.app')

@section('content')
@php
    $isSubmitted = (bool) $readOnly;
    $sectionLabels = config('online_interview.sections', []);
@endphp

<section class="card {{ $isSubmitted ? 'readonly' : '' }}" aria-label="Online Interview">
    <div class="row" style="justify-content:space-between;align-items:flex-start">
        <div>
            <span class="tag">ONLINE INTERVIEW</span>
            @if($isSubmitted)
                <span class="tag ok" style="margin-left:6px">SUBMITTED · READ-ONLY</span>
            @endif
        </div>
        <a class="btn ghost" style="padding:8px 12px;min-height:36px;font-size:14px" href="{{ route('applications.show', $application) }}">← Back to dashboard</a>
    </div>
    <h1 style="margin-top:10px">
        {{ $isSubmitted ? 'Your submitted answers' : 'Tell us about your journey' }}
    </h1>
    <p class="sub">
        One answer field per question. Write freely in English, Malayalam, Manglish or any mix — the text you write is the source we keep.
        @if(!$isSubmitted) Press <b>Save and continue</b> frequently; you can close the tab and resume later. @endif
    </p>

    <div class="progress" aria-label="Interview progress">
        <div class="bar" role="progressbar" aria-valuemin="0" aria-valuemax="100" aria-valuenow="{{ $progress['total'] ? (int)(($progress['answered']/$progress['total'])*100) : 0 }}">
            <span style="width:{{ $progress['total'] ? (int)(($progress['answered']/$progress['total'])*100) : 0 }}%"></span>
        </div>
        <div class="progress-meta">
            <div>Answered <b>{{ $progress['answered'] }}</b> / {{ $progress['total'] }}</div>
            <div>Required <b>{{ $progress['required_answered'] }}</b> / {{ $progress['required_total'] }}</div>
            @if (! $isSubmitted && ! empty($progress['missing_required']))
                <div style="color:var(--bad);font-weight:600">{{ count($progress['missing_required']) }} required left</div>
            @endif
            @if (! $isSubmitted && empty($progress['missing_required']))
                <div style="color:var(--ok);font-weight:600">Ready to submit</div>
            @endif
        </div>
    </div>
</section>

@if(!$isSubmitted)
    <section class="card" style="padding:14px 16px">
        @include('partials.interview-notices', ['notice' => 'reminder', 'application' => $application])
    @include('partials.panel-guidance', ['key' => 'interview'])
    </section>
@endif
@if(!$isSubmitted && ! empty($progress['missing_required']))
    <section class="card" style="padding:14px 16px">
        <div class="missbox" role="note" style="margin:0" aria-live="polite">
            Required questions still pending: {{ implode(', ', array_map('strtoupper', $progress['missing_required'])) }}. Complete them to unlock Submit.
        </div>
    </section>
@endif
@if($isSubmitted && $submittedAt)
    <section class="card" style="padding:14px 16px">
        <div class="warnbox" role="status" style="margin:0;background:#eef7f1;border-left-color:#2e8b57;color:#0e4a23">
            Submitted on {{ \Illuminate\Support\Carbon::parse($submittedAt)->format('l, j F Y · H:i') }}. Editorial will prepare a draft and contact you for review before publication. This interview is now read-only.
        </div>
    </section>
@endif

<form id="interview-form" method="POST" action="{{ route('online-interview.save', $application) }}" class="stack" @if($isSubmitted) aria-disabled="true" @endif>
    @csrf
    <input type="hidden" name="_method" value="PATCH">
    <input type="hidden" name="honey_bot" value="" maxlength="0" autocomplete="off" tabindex="-1" aria-hidden="true">

    @foreach($sections as $sectionKey => $sectionQs)
        <details class="stack" @if($loop->first) open @endif>
            <summary>
                PART {{ $loop->iteration }} · {{ $sectionLabels[$sectionKey] ?? ucwords(str_replace('_',' ',$sectionKey)) }}
                <span style="float:right;font-weight:500;color:var(--ink-soft)">
                    {{ count($sectionQs) }} question{{ count($sectionQs) !== 1 ? 's' : '' }}
                </span>
            </summary>
            <div class="card" style="margin-top:12px">
                <div class="stack">
                    @foreach($sectionQs as $q)
                        @php
                            $qid = (string)($q['id'] ?? '');
                            $required = !empty($q['required']);
                            $existing = isset($answers[$qid]) ? (string)$answers[$qid] : '';
                        @endphp
                        <div class="field">
                            <div class="q-meta">
                                <span class="q-sec">{{ $sectionLabels[$sectionKey] ?? $sectionKey }}</span>
                                <span class="q-num">{{ strtoupper($qid) }}</span>
                                @if($required)
                                    <span class="req" aria-label="Required">· Required</span>
                                @else
                                    <span class="list-pill">Optional</span>
                                @endif
                            </div>
                            <div class="bilingual">
                                <label class="en" for="q-{{ $qid }}">{{ $q['label_en'] ?? '' }}</label>
                                <span class="ml">{{ $q['label_ml'] ?? '' }}</span>
                            </div>
                            @if(!empty($q['help_en']))
                                <div class="hint">{{ $q['help_en'] }}</div>
                            @endif
                            <textarea
                                id="q-{{ $qid }}"
                                name="answers[{{ $qid }}]"
                                rows="6"
                                maxlength="20000"
                                data-qid="{{ $qid }}"
                                @if($isSubmitted)
                                    disabled readonly aria-disabled="true"
                                @endif
                            >{{ old('answers.'.$qid, $existing) }}</textarea>
                            <div class="hint bytes" data-count-for="{{ $qid }}">
                                @if($existing !== '') {{ mb_strlen($existing) }} characters saved. @else 0 characters @endif
                            </div>
                        </div>
                        @if(!$loop->last)<div class="divider"></div>@endif
                    @endforeach
                </div>
            </div>
        </details>
    @endforeach
</form>

<section class="card" style="padding:14px 16px 18px">
    @if(!$isSubmitted)
        <div style="margin-bottom:14px">@include('partials.interview-notices', ['notice' => 'preparation'])</div>
    @endif
    <form method="POST" action="{{ route('online-interview.submit', $application) }}" id="submit-form" onsubmit="return confirm('Submit this Online Interview for editorial processing? Once submitted, answers become read-only and ordinary editing is locked.');">
        @csrf
        <label class="hint" style="display:flex;gap:8px;align-items:flex-start;margin:0 0 12px">
            <input type="checkbox" name="questionnaire_confirmed" value="1" @checked(old('questionnaire_confirmed')) @if($isSubmitted) disabled @endif>
            <span>I confirm that these answers are the questionnaire I am submitting.</span>
        </label>
        @error('questionnaire_confirmed')<p class="hint" style="color:#7a1414">{{ $message }}</p>@enderror
        <label class="hint" style="display:flex;gap:8px;align-items:flex-start;margin:0 0 12px">
            <input type="checkbox" name="accuracy_confirmed" value="1" @checked(old('accuracy_confirmed')) @if($isSubmitted) disabled @endif>
            <span>
                I confirm that the information and material I am providing are true and accurate to the best of my knowledge, and that I have the right to share them. I understand that JanNayaks does not independently verify them and that I am responsible for their accuracy.
                <span style="display:block;margin-top:6px">
                    ഞാൻ സമർപ്പിക്കുന്ന വിവരങ്ങളും രേഖകളും എന്റെ അറിവിലും വിശ്വാസത്തിലും സത്യവും കൃത്യവുമാണെന്ന് ഇതിനാൽ സ്ഥിരീകരിക്കുന്നു. ഈ വിവരങ്ങളും രേഖകളും സമർപ്പിക്കുന്നതിനും പ്രസിദ്ധീകരണത്തിനായി ഉപയോഗിക്കുന്നതിനും എനിക്ക് ആവശ്യമായ അവകാശമുണ്ടെന്നും സ്ഥിരീകരിക്കുന്നു.
                    <span style="display:block;margin-top:4px">
                        JanNayaks ഈ വിവരങ്ങൾ സ്വതന്ത്രമായി സ്ഥിരീകരിക്കുന്നില്ലെന്നും അവയുടെ കൃത്യതയുടെ ഉത്തരവാദിത്തം എനിക്കാണെന്നും ഞാൻ മനസ്സിലാക്കുന്നു.
                    </span>
                </span>
            </span>
        </label>
        @error('accuracy_confirmed')<p class="hint" style="color:#7a1414">{{ $message }}</p>@enderror
        @php($turnstile = app(\App\Services\TurnstileService::class))
        @if($turnstile->enabled() && ! $isSubmitted)
            <div style="margin:14px 0 4px">
                <div class="cf-turnstile" data-sitekey="{{ $turnstile->sitekey() }}" data-theme="auto" data-language="auto" data-expired-callback="jntsExpired" data-error-callback="jntsError"></div>
                <p class="hint" id="jn-turnstile-hint" style="display:none;color:#7a5100;margin:8px 0 0"></p>
                @error('turnstile')<p class="hint" style="color:#7a1414;margin:8px 0 0">{{ $message }}</p>@enderror
                <p class="hint" style="margin:8px 0 0">Security verification protects this submission. Your answers are saved even if verification needs a retry.</p>
            </div>
            <script src="https://challenges.cloudflare.com/turnstile/v0/api.js" async defer></script>
            <script>
            // Turnstile tokens are single-use and expire after a few minutes.
            // Long interview sessions routinely outlive the first token, so the
            // widget is reset automatically on expiry/error and before a submit
            // that has no fresh token. Answers are never affected.
            window.jntsExpired = function () {
                try { if (window.turnstile) { turnstile.reset(); } } catch (e) { }
                var el = document.getElementById('jn-turnstile-hint');
                if (el) {
                    el.textContent = 'Security check refreshed — please complete it and submit again. സുരക്ഷാ പരിശോധന പുതുക്കി; ദയവായി വീണ്ടും സമര്‍പ്പിക്കുക.';
                    el.style.display = 'block';
                }
            };
            window.jntsError = function () { window.jntsExpired(); };
            document.addEventListener('DOMContentLoaded', function () {
                var form = document.getElementById('submit-form');
                if (!form) { return; }
                form.addEventListener('submit', function (ev) {
                    if (!window.turnstile) { return; }
                    var resp = '';
                    try { resp = window.turnstile.getResponse() || ''; } catch (e) { resp = ''; }
                    if (!resp) {
                        ev.preventDefault();
                        try { window.turnstile.reset(); } catch (e) { }
                        var el = document.getElementById('jn-turnstile-hint');
                        if (el) {
                            el.textContent = 'Security check is refreshing — please complete it and submit again in a moment. സുരക്ഷാ പരിശോധന പുതുക്കുന്നു; കുറച്ചു കഴിഞ്ഞ് വീണ്ടും സമര്‍പ്പിക്കുക.';
                            el.style.display = 'block';
                        }
                    }
                });
            });
            </script>
        @endif

        <div class="actions">
            @if($isSubmitted)
                <a class="btn primary" href="{{ route('applications.show', $application) }}">← Back to dashboard</a>
            @else
                <button class="btn ghost" type="submit" form="interview-form" formaction="{{ route('online-interview.save', $application) }}" formmethod="POST">
                    💾 Save and continue (partial)
                </button>
                <button class="btn primary" type="submit" @if(!empty($progress['missing_required'])) disabled aria-disabled="true" @endif>
                    Submit for editorial processing →
                </button>
            @endif
        </div>
        <p class="hint" style="margin-top:10px">
            @if(!empty($progress['missing_required']))
                Complete the {{ count($progress['missing_required']) }} remaining required questions to enable Submit.
            @else
                Submitting this questionnaire does not publish your profile.
            @endif
        </p>
    </form>
</section>

<div id="savedToast" class="saved-toast" role="status" aria-live="polite">Saved</div>
@endsection

@push('scripts')
<script>
(function(){
    var form = document.getElementById('interview-form');
    if (!form) return;
    var toast = document.getElementById('savedToast');
    var counts = document.querySelectorAll('[data-count-for]');
    function updateCounts(){
        counts.forEach(function(el){
            var qid = el.getAttribute('data-count-for');
            var ta = document.getElementById('q-'+qid);
            if (!ta) return;
            ta.addEventListener('input', function(){
                var n = (ta.value || '').length;
                el.textContent = n + ' characters' + ((ta.value || '').trim() === '' ? '.' : ' — not saved yet.');
            });
        });
    }
    updateCounts();

    var submitting = false;
    form.addEventListener('submit', function(e){
        if (submitting) return;
        submitting = true;
        var originalAction = form.getAttribute('action');
        // The save button sets formaction/formmethod, modern browsers populate the <form>'s action/method
        // but we ensure we always POST to save endpoint for the top-level partial form.
        if (originalAction === '{{ route('online-interview.save', $application) }}') {
            // proceed normally
        }
        var data = new FormData(form);
        var xhr = new XMLHttpRequest();
        xhr.open('POST', form.getAttribute('action') || '{{ route('online-interview.save', $application) }}', true);
        xhr.setRequestHeader('Accept', 'application/json');
        xhr.onreadystatechange = function(){
            if (xhr.readyState !== 4) return;
            submitting = false;
            var status = xhr.status;
            try { var payload = JSON.parse(xhr.responseText || '{}'); } catch(err) { var payload = {}; }
            if (status >= 200 && status < 300 && payload.ok) {
                var saved = payload.saved ?? 0;
                var prog = payload;
                if (toast) {
                    toast.textContent = 'Saved ' + saved + ' answer' + (saved === 1 ? '' : 's') + ' · ' + (prog.required_answered ?? 0) + '/' + (prog.required_total ?? 0) + ' required.';
                    toast.classList.add('show');
                    setTimeout(function(){ toast.classList.remove('show'); }, 1800);
                }
                // Update per-question "saved" counters to reflect actually persisted length from server? Not available here; set counter suffix to "saved".
                document.querySelectorAll('textarea[data-qid]').forEach(function(ta){
                    var val = ta.value || '';
                    var id = ta.getAttribute('data-qid');
                    var label = document.querySelector('[data-count-for="'+id+'"]');
                    if (label && val.trim() !== '') label.textContent = (val.length) + ' characters · saved.';
                });
                // Update progress bar
                var total = Math.max(1, parseInt(prog.total || '0', 10));
                var answered = parseInt(prog.answered || '0', 10);
                var pct = Math.round((answered/total)*100);
                var bars = document.querySelectorAll('.progress .bar > span');
                bars.forEach(function(b){ b.style.width = pct + '%'; });
                var meta = document.querySelectorAll('.progress-meta > div');
                if (meta[0]) meta[0].innerHTML = 'Answered <b>'+answered+'</b> / '+total;
                if (meta[1]) meta[1].innerHTML = 'Required <b>'+(prog.required_answered || 0)+'</b> / '+(prog.required_total || 0);
                if (meta[2]) meta[2].innerHTML = (prog.missing_required && prog.missing_required.length)
                    ? '<span style="color:var(--bad);font-weight:600">'+prog.missing_required.length+' required left</span>'
                    : '<span style="color:var(--ok);font-weight:600">Ready to submit</span>';
                var submitBtn = document.querySelector('#submit-form .btn.primary');
                if (submitBtn && (!prog.missing_required || prog.missing_required.length === 0)) {
                    submitBtn.disabled = false; submitBtn.removeAttribute('aria-disabled');
                }
            } else if (status === 422) {
                if (toast) { toast.textContent = 'Missing required — scroll up to highlighted.'; toast.classList.add('show'); setTimeout(function(){toast.classList.remove('show');},2200); }
            } else {
                if (toast) { toast.textContent = 'Could not save. Try again in a moment.'; toast.classList.add('show'); setTimeout(function(){toast.classList.remove('show');},2200); }
            }
        };
        xhr.send(data);
        e.preventDefault();
    });
})();
</script>
@endpush
