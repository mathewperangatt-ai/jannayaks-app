<?php

namespace App\Http\Controllers;

use App\Models\Application;
use App\Services\ApplicationPaymentStateService;
use App\Services\ApplicationWorkflowService;
use App\Services\ConsentRecordingService;
use App\Services\OnlineInterviewService;
use App\Support\InterviewSubmissionDeadline;
use App\Support\OnlineInterviewCatalog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\View\View;

class OnlineInterviewController extends Controller
{
    public const SUBMITTED_MESSAGE = 'Your Online Interview has been submitted. Please wait for the JanNayaks editorial team to contact you.';

    /** P2-15 (Phase 2 QA): server-side cap on a single interview answer. */
    private const MAX_ANSWER_LENGTH = 5000;

    public function __construct(
        private readonly OnlineInterviewService $interview,
    ) {}

    public function show(Request $request, Application $application): JsonResponse|RedirectResponse|View
    {
        if (! Auth::check()) {
            return $this->unauth($request, 'Login required.');
        }
        if ((int) $application->user_id !== (int) Auth::id()) {
            return $this->forbid($request, 'This interview is not yours.');
        }
        if (! $this->interviewIsOpen($application)) {
            return $this->paymentGate($request, $application);
        }
        if (! in_array((string) $application->source_method, (array) config('online_interview.submission.valid_source_methods_for_interview', ['online_interview']), true)) {
            return $this->forbid($request, 'This application is not an Online Interview intake.');
        }
        if ($application->isInterviewSubmitted()) {
            $readOnly = true;
        } else {
            $readOnly = false;
            InterviewSubmissionDeadline::recordFirstStart($application);
        }

        $questions = OnlineInterviewCatalog::questionsForTier($application->package_tier);
        $answers = $this->interview->loadAnswersMap($application);
        $progress = OnlineInterviewCatalog::progress($application->package_tier, $answers);

        $sections = [];
        foreach ($questions as $q) {
            $sections[(string) ($q['section'] ?? '')][] = $q;
        }

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'application_id' => $application->id,
                'package_tier' => $application->package_tier,
                'read_only' => $readOnly,
                'submitted_at' => $application->online_interview_completed_at?->toIso8601String(),
                'sections' => $sections,
                'allowed_qids' => OnlineInterviewCatalog::idsForTier($application->package_tier),
                'answers' => $answers,
                'progress' => $progress,
            ]);
        }

        return view('interview.show', [
            'application' => $application,
            'sections' => $sections,
            'answers' => $answers,
            'progress' => $progress,
            'readOnly' => $readOnly,
            'submittedAt' => $application->online_interview_completed_at,
            'package_tier' => $application->package_tier,
            'allowed_qids' => OnlineInterviewCatalog::idsForTier($application->package_tier),
        ]);
    }

    public function save(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        if (! Auth::check()) {
            return $this->unauth($request, 'Login required.');
        }
        if ((int) $application->user_id !== (int) Auth::id()) {
            return $this->forbid($request, 'This interview is not yours.');
        }
        if (! $this->interviewIsOpen($application)) {
            return $this->paymentGate($request, $application);
        }
        if ($application->isInterviewSubmitted()) {
            return $this->forbid($request, 'This interview has already been submitted.');
        }
        if (! in_array((string) $application->source_method, (array) config('online_interview.submission.valid_source_methods_for_interview', ['online_interview']), true)) {
            return $this->forbid($request, 'This application is not an Online Interview intake.');
        }

        // A4 — autosaves use their OWN budget. Sharing the submit limiter key
        // let an autosave consume the submit duplicate-suppression window.
        $rateKey = 'ol-save:user:'.(int) Auth::id();
        if (! RateLimiter::attempt($rateKey, 30, fn () => true, 60)) {
            return $this->validationFail($request, ['save' => ['Too many autosaves. Please wait a moment.']]);
        }

        InterviewSubmissionDeadline::recordFirstStart($application);

        $answers = $request->input('answers', []);
        $singletonQid = $request->input('question_id');
        $singletonVal = $request->input('answer');
        if (! is_array($answers) && $singletonQid === null) {
            return $this->validationFail($request, ['answers' => ['Provide answers or a single question_id/answer pair.']]);
        }

        $toSave = [];
        if ($singletonQid !== null) {
            $qid = (string) $singletonQid;
            if (! preg_match('/^[A-Za-z0-9_.-]+$/', $qid)) {
                return $this->validationFail($request, ['question_id' => ['Invalid question identifier.']]);
            }
            $value = is_scalar($singletonVal) ? (string) $singletonVal : '';
            if (mb_strlen($value) > self::MAX_ANSWER_LENGTH) {
                // P2-15 (Phase 2 QA): interview answers need a server-side cap;
                // the database must not become an unbounded blob store.
                return $this->validationFail($request, ['answers' => ['Each answer must be 5000 characters or fewer.']]);
            }
            $toSave[$qid] = $value;
        } else {
            foreach ($answers as $qid => $value) {
                $qid = (string) $qid;
                if (! preg_match('/^[A-Za-z0-9_.-]+$/', $qid)) {
                    continue;
                }
                $text = is_scalar($value) ? (string) $value : '';
                if (mb_strlen($text) > self::MAX_ANSWER_LENGTH) {
                    return $this->validationFail($request, ['answers' => ['Each answer must be 5000 characters or fewer.']]);
                }
                $toSave[$qid] = $text;
            }
        }

        $summary = $this->interview->saveAnswers($application, $toSave);

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'saved' => $summary['saved'] ?? 0,
                'answered' => $summary['answered'] ?? 0,
                'total' => $summary['total'] ?? 0,
                'required_answered' => $summary['required_answered'] ?? 0,
                'required_total' => $summary['required_total'] ?? 0,
                'saved_at' => now()->toIso8601String(),
            ]);
        }

        return redirect()->route('online-interview.show', ['application' => $application->id])
            ->with('saved', 'Interview answers saved.');
    }

    public function submit(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        if (! Auth::check()) {
            return $this->unauth($request, 'Login required.');
        }
        if ((int) $application->user_id !== (int) Auth::id()) {
            return $this->forbid($request, 'This interview is not yours.');
        }
        if (! $this->interviewIsOpen($application)) {
            return $this->paymentGate($request, $application);
        }
        if ($application->isInterviewSubmitted()) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => true,
                    'already_submitted' => true,
                    'submitted_at' => $application->online_interview_completed_at?->toIso8601String(),
                ]);
            }

            return redirect()->route('applications.show', ['application' => $application->id])
                ->with('interview_submitted', self::SUBMITTED_MESSAGE);
        }
        if (! in_array((string) $application->source_method, (array) config('online_interview.submission.valid_source_methods_for_interview', ['online_interview']), true)) {
            return $this->forbid($request, 'This application is not an Online Interview intake.');
        }

        // A4 — persist any answers the browser submitted along with the
        // submit request (autosave may not have flushed the latest
        // keystrokes), using the same sanitization as save().
        $submittedAnswers = [];
        $rawAnswers = $request->input('answers', []);
        if (is_array($rawAnswers)) {
            foreach ($rawAnswers as $qid => $value) {
                $qid = (string) $qid;
                if (! preg_match('/^[A-Za-z0-9_.-]+$/', $qid)) {
                    continue;
                }
                $submittedAnswers[$qid] = is_scalar($value) ? (string) $value : '';
            }
            if ($submittedAnswers !== []) {
                $this->interview->saveAnswers($application, $submittedAnswers);
            }
        }

        // Cloudflare Turnstile (Managed mode): mandatory server-side
        // verification before the submission is accepted. Runs AFTER the
        // answers above were persisted, so a failed verification never
        // erases applicant-entered content — the applicant retries with
        // every answer intact. Tokens are single-use and short-lived on
        // Cloudflare's side; missing, invalid, expired and reused tokens
        // all fail closed.
        $turnstile = app(\App\Services\TurnstileService::class);
        if ($turnstile->enabled() && ! $turnstile->verify(
            (string) $request->input('cf-turnstile-response'),
            (string) $request->ip(),
        )) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'error' => 'Security verification failed or expired. Please complete the verification and submit again — your application has NOT been submitted yet, and your saved answers are retained. നിങ്ങളുടെ അപേക്ഷ ഇതുവരെ സമർപ്പിച്ചിട്ടില്ല; സേവ് ചെയ്ത ഉത്തരങ്ങൾ സൂക്ഷിച്ചിട്ടുണ്ട്.',
                    'turnstile_failed' => true,
                ], 422);
            }

            return back()
                ->withInput()
                ->withErrors([
                    'turnstile' => 'Security verification failed or expired. Please complete the verification below and submit again — your application has NOT been submitted yet, and your saved answers are retained. സുരക്ഷാ പരിശോധന പരാജയപ്പെട്ടു/കാലഹരണപ്പെട്ടു — നിങ്ങളുടെ അപേക്ഷ ഇതുവരെ സമർപ്പിച്ചിട്ടില്ല; സേവ് ചെയ്ത ഉത്തരങ്ങൾ സൂക്ഷിച്ചിട്ടുണ്ട്.',
                ]);
        }

        // Validation BEFORE rate limiting: a failed validation must not
        // consume the submit budget, so a corrected resubmission is possible.
        $answers = $this->interview->loadAnswersMap($application);
        $progress = OnlineInterviewCatalog::progress($application->package_tier, $answers);
        if ($progress['missing_required'] !== []) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'error' => 'Please complete all required questions before submitting.',
                    'missing_required' => $progress['missing_required'],
                    'required_answered' => $progress['required_answered'],
                    'required_total' => $progress['required_total'],
                ], 422);
            }

            return back()
                ->withErrors([
                    'submit' => 'Please complete all required questions before submitting. Missing: '.count($progress['missing_required']).'.',
                ]);
        }

        // Owner decision (photograph workflow, 18 December 2026): the primary
        // profile photograph is MANDATORY before submission. The applicant is
        // redirected to the Photographs page where the upload belongs; the
        // saved interview answers are retained. Placed with the other
        // pre-rate-limiter validations so a missing photograph never consumes
        // the duplicate-suppression budget.
        $primaryPhotoMissing = true;
        if ($application->profile instanceof \App\Models\Profile) {
            $primaryPhotoMissing = ! \App\Models\MediaItem::query()
                ->where('mediable_type', $application->profile->getMorphClass())
                ->where('mediable_id', $application->profile->id)
                ->where('media_type', \App\Models\MediaItem::TYPE_PROFILE_PHOTO)
                ->where('is_primary', true)
                ->where('review_status', '!=', \App\Models\MediaItem::REVIEW_REJECTED)
                ->exists();
        }

        if ($primaryPhotoMissing) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'error' => 'A primary profile photograph is required before submission. Upload it in the Photographs section — your answers are saved. സമർപ്പിക്കുന്നതിന് മുൻപ് പ്രധാന ഫോട്ടോ ആവശ്യമാണ്; ഉത്തരങ്ങൾ സൂക്ഷിച്ചിട്ടുണ്ട്.',
                    'redirect_to' => route('applications.media', $application),
                ], 422);
            }

            return redirect()
                ->route('applications.media', $application)
                ->with('error', 'A primary profile photograph is required before your application can be submitted. Upload it below — your interview answers are saved. സമർപ്പിക്കുന്നതിന് മുൻപ് പ്രധാന ഫോട്ടോ ആവശ്യമാണ്; ഉത്തരങ്ങൾ സൂക്ഷിച്ചിട്ടുണ്ട്.');
        }

        if (! $request->boolean('questionnaire_confirmed')) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'error' => 'Confirm that these answers are the questionnaire you are submitting.',
                    'errors' => [
                        'questionnaire_confirmed' => ['Confirmation of this questionnaire submission is required.'],
                    ],
                ], 422);
            }

            return back()->withErrors([
                'questionnaire_confirmed' => 'Confirmation of this questionnaire submission is required.',
            ]);
        }

        if (! $request->boolean('accuracy_confirmed')) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'error' => 'The accuracy declaration is required before submitting.',
                    'errors' => [
                        'accuracy_confirmed' => ['The accuracy declaration is required before submitting.'],
                    ],
                ], 422);
            }

            return back()->withErrors([
                'accuracy_confirmed' => 'The accuracy declaration is required before submitting.',
            ]);
        }

        $rateKey = 'ol-submit:user:'.(int) Auth::id();
        if (! RateLimiter::attempt($rateKey, 1, fn () => true, (int) config('online_interview.submission.prevent_duplicate_within_seconds', 30))) {
            if ($request->expectsJson()) {
                return response()->json([
                    'ok' => false,
                    'error' => 'Please wait before submitting again.',
                    'retry_in_seconds' => (int) config('online_interview.submission.prevent_duplicate_within_seconds', 30),
                ], 429);
            }

            return back()->withErrors(['submit' => 'Please wait before submitting again.']);
        }

        $confirmedAnswers = $this->interview->loadAnswersMap($application);
        ksort($confirmedAnswers);
        app(ApplicationWorkflowService::class)->markInterviewSubmitted(
            $application,
            $request->user(),
            OnlineInterviewCatalog::VERSION,
            hash('sha256', (string) json_encode($confirmedAnswers, JSON_UNESCAPED_UNICODE)),
        );
        $application->refresh();

        app(ConsentRecordingService::class)->recordOnce(
            $request->user(),
            ConsentRecordingService::KEY_INTERVIEW_AI_PROCESSING,
            $request->ip(),
            (string) $request->userAgent(),
        );

        app(ConsentRecordingService::class)->recordAccuracyDeclaration(
            $application,
            $request->user(),
            $request->ip(),
            (string) $request->userAgent(),
        );

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => true,
                'submitted_at' => $application->online_interview_completed_at->toIso8601String(),
                'application_id' => $application->id,
                'next_step' => 'editorial_processing',
                'status' => $application->status,
                'redirect_to' => route('applications.show', ['application' => $application->id]),
            ]);
        }

        return redirect()->route('applications.show', ['application' => $application->id])
            ->with('interview_submitted', self::SUBMITTED_MESSAGE);
    }

    private function interviewIsOpen(Application $application): bool
    {
        return $application->isInterviewSubmitted()
            || $application->interviewIsOpenBeforePayment()
            || app(ApplicationPaymentStateService::class)->unlocksInterviewOrUploads($application);
    }

    private function unauth(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'error' => $message], 401);
        }

        return redirect()->route('login')->withErrors(['auth' => $message]);
    }

    private function forbid(Request $request, string $message): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'error' => $message], 403);
        }

        return redirect()->route('home')->withErrors(['interview' => $message]);
    }

    private function paymentGate(Request $request, Application $application): JsonResponse|RedirectResponse
    {
        $message = 'Complete payment for this application before continuing the Online Interview.';

        if ($request->expectsJson()) {
            return response()->json([
                'ok' => false,
                'error' => $message,
                'redirect_to' => route('applications.payment', ['application' => $application->id]),
            ], 403);
        }

        return redirect()
            ->route('applications.payment', ['application' => $application->id])
            ->withErrors(['payment' => $message]);
    }

    /**
     * @param  array<string,list<string>>  $bag
     */
    private function validationFail(Request $request, array $bag): JsonResponse|RedirectResponse
    {
        if ($request->expectsJson()) {
            return response()->json(['ok' => false, 'error' => 'Validation failed.', 'errors' => $bag], 422);
        }

        return back()->withErrors($bag)->withInput();
    }
}
