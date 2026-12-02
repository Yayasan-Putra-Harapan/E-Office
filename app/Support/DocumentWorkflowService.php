<?php

namespace App\Support;

use App\Models\DocumentWorkflowHistory;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class DocumentWorkflowService
{
    public function __construct(private readonly DocumentWorkflowStateMachine $stateMachine) {}

    /**
     * @return array{state: string, output: string}
     */
    public function transition(Model $document, string $event, User $actor): array
    {
        $fromState = (string) $document->getAttribute('status');
        $transition = $this->stateMachine->transition($fromState, $event);

        $document->forceFill(['status' => $transition['state']])->save();
        $this->record($document, $actor, $event, $fromState, $transition['state'], $transition['output']);

        return $transition;
    }

    public function record(
        Model $document,
        User $actor,
        string $event,
        ?string $fromState,
        string $toState,
        string $output,
    ): DocumentWorkflowHistory {
        return $document->workflowHistory()->create([
            'actor_id' => $actor->id,
            'event' => $event,
            'from_state' => $fromState,
            'to_state' => $toState,
            'output' => $output,
        ]);
    }
}
