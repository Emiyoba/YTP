<?php

namespace App\Modules\Opportunities\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Opportunities\Http\Requests\SavePostingRequest;
use App\Modules\Opportunities\Models\Application;
use App\Modules\Opportunities\Models\Interview;
use App\Modules\Opportunities\Services\Applications;
use App\Modules\Opportunities\Services\Interviews;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

/**
 * Interview scheduling (M3.9.3, D-128 J6): the organisation proposes and cancels; the applicant
 * accepts or asks for another time. Times are entered and shown in Lusaka time.
 */
class InterviewController extends Controller
{
    public function __construct(
        private readonly Applications $applications,
        private readonly Interviews $interviews,
    ) {}

    public function propose(Request $request, string $organisation, string $posting, string $application): JsonResponse
    {
        [, , $model] = $this->applications->forOrganisation($request->user(), $organisation, $posting, $application);
        $data = $request->validate([
            'date' => ['required', 'date_format:Y-m-d'],
            'time' => ['required', 'date_format:H:i'],
            'duration_minutes' => ['required', 'integer', 'min:'.Interview::MIN_MINUTES, 'max:'.Interview::MAX_MINUTES],
            'mode' => ['required', Rule::in(Interview::MODES)],
            'location' => ['nullable', 'required_if:mode,in_person', 'string', 'min:2', 'max:200'],
            'video_link' => ['nullable', 'required_if:mode,video', 'string', 'max:500', 'url:https', 'starts_with:https://'],
            'note' => ['nullable', 'string', 'max:1000'],
        ], [
            'location.required_if' => 'Give the place of the interview.',
            'video_link.required_if' => 'Give the video call link.',
            'video_link.url' => 'Give a full video call link starting with https://.',
            'video_link.starts_with' => 'Give a full video call link starting with https://.',
        ]);
        $data['starts_at'] = Carbon::createFromFormat('Y-m-d H:i', "{$data['date']} {$data['time']}", SavePostingRequest::TIMEZONE)->utc();
        $interview = $this->interviews->propose($request->user(), $model, $data);

        return response()->json(['data' => Interviews::present($interview)], 201);
    }

    public function cancel(Request $request, string $organisation, string $posting, string $application, string $interview): JsonResponse
    {
        [, , $model] = $this->applications->forOrganisation($request->user(), $organisation, $posting, $application);
        $data = $request->validate(['reason' => ['required', 'string', 'min:2', 'max:500']]);
        $found = Interview::where('application_id', $model->id)->findOrFail($interview);

        return response()->json(['data' => Interviews::present($this->interviews->cancel($request->user(), $model, $found, $data['reason']))]);
    }

    /** The applicant's answer: accept, or ask for another time with a message. */
    public function respond(Request $request, string $application, string $interview): JsonResponse
    {
        $model = Application::where('user_id', $request->user()->id)->whereKey($application)->first();
        abort_if($model === null, 404);
        $data = $request->validate([
            'answer' => ['required', Rule::in(['accept', 'another_time'])],
            'message' => ['nullable', 'required_if:answer,another_time', 'string', 'max:500'],
        ], ['message.required_if' => 'Say which days or times suit you better.']);
        $found = Interview::where('application_id', $model->id)->findOrFail($interview);
        $answered = $this->interviews->respond($request->user(), $model, $found, $data['answer'] === 'accept', $data['message'] ?? null);

        return response()->json(['data' => Interviews::present($answered)]);
    }
}
