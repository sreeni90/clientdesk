<?php

namespace App\Http\Controllers\ClientDesk;

use App\Actions\ClientDesk\LogActivity;
use App\Actions\ClientDesk\Reminders;
use App\Http\Controllers\Controller;
use App\Models\Activity;
use App\Support\ClientDesk\MailSync;
use App\Support\CurrentWorkspace;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/** Notes on the timeline, follow-ups and the Today screen. */
class FollowUpController extends Controller
{
    use FindsRecords;

    public function today(Request $request, CurrentWorkspace $current): View
    {
        $workspace = $current->workspace;
        $this->authorize('crm.use', $workspace);
        MailSync::afterResponseIfStale($workspace);
        $user = $request->user();
        $team = $user->can('crm.team', $workspace);
        // A manager sees their own list by default and may pick a person or the whole team.
        $filter = $request->query('owner', $team ? 'me' : null);
        $ownerFilter = match (true) {
            ! $team, $filter === 'me' => $user->id,
            $filter === 'team' => null,
            default => (int) $filter ?: $user->id,
        };

        return view('clientdesk.today', [
            'workspace' => $workspace,
            'groups' => Reminders::today($workspace, $user, $ownerFilter),
            'team' => $team,
            'filter' => $team ? (string) $filter : 'me',
            'members' => $team ? $workspace->activeUsers() : collect(),
        ]);
    }

    public function storeActivity(Request $request, CurrentWorkspace $current, LogActivity $log, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'update');
        $data = $request->validate([
            'type' => ['required', Rule::in(Activity::LOGGABLE)],
            'note' => ['required', 'string', 'max:5000'],
        ]);
        $log->handle($request->user(), $contact, $data['type'], $data['note']);

        return redirect()->route('contacts.show', [$workspace->slug, $contact->id])->with('status', 'Added to the timeline.')->setStatusCode(303);
    }

    public function storeReminder(Request $request, CurrentWorkspace $current, Reminders $reminders, int $contact): RedirectResponse
    {
        $workspace = $current->workspace;
        $contact = $this->contact($request, $workspace, $contact, 'update');
        $data = $request->validate([
            'follow_up' => ['required', 'string', 'max:160'],
            'due_date' => ['required', 'date_format:Y-m-d'],
            'due_time' => ['nullable', 'date_format:H:i'],
            'owner_id' => ['nullable', 'integer'],
            'deal_id' => ['nullable', 'integer'],
        ], ['follow_up.required' => 'Say what the follow-up is.']);
        $data['title'] = $data['follow_up'];
        $reminders->schedule($request->user(), $contact, $data);

        return redirect()->route('contacts.show', [$workspace->slug, $contact->id])->with('status', 'Follow-up booked.')->setStatusCode(303);
    }

    public function complete(Request $request, CurrentWorkspace $current, Reminders $reminders, int $reminder): RedirectResponse
    {
        $workspace = $current->workspace;
        $reminders->complete($request->user(), $this->reminder($request, $workspace, $reminder));

        return $this->back($request, $workspace, 'Follow-up marked done.');
    }

    public function reschedule(Request $request, CurrentWorkspace $current, Reminders $reminders, int $reminder): RedirectResponse
    {
        $workspace = $current->workspace;
        $reminder = $this->reminder($request, $workspace, $reminder);
        // Each follow-up on the Today screen has its own form, so its errors use their own bag.
        $data = $request->validateWithBag('reminder'.$reminder->id, [
            'due_date' => ['required', 'date_format:Y-m-d'],
            'due_time' => ['nullable', 'date_format:H:i'],
        ]);
        $reminders->reschedule($request->user(), $reminder, $data['due_date'], $data['due_time'] ?? null);

        return $this->back($request, $workspace, 'Follow-up moved.');
    }

    private function back(Request $request, $workspace, string $status): RedirectResponse
    {
        $target = $request->input('return') === 'contact' && $request->filled('contact')
            ? route('contacts.show', [$workspace->slug, $request->integer('contact')])
            : route('today', array_filter([$workspace->slug, 'owner' => $request->input('owner')]));

        return redirect($target)->with('status', $status)->setStatusCode(303);
    }
}
