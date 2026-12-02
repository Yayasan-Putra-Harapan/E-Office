<?php

namespace Tests\Feature;

use App\Support\DocumentWorkflowStateMachine;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class DocumentWorkflowStateMachineTest extends TestCase
{
    public function test_valid_events_return_the_next_state_and_mealy_output(): void
    {
        $machine = new DocumentWorkflowStateMachine;

        $transition = $machine->transition(DocumentWorkflowStateMachine::DRAFT, 'ajukan');

        $this->assertSame(DocumentWorkflowStateMachine::MENUNGGU_ADMIN, $transition['state']);
        $this->assertSame('Pengajuan dikirim ke Admin.', $transition['output']);
    }

    public function test_waka_approval_advances_to_principal_and_completed_documents_are_terminal(): void
    {
        $machine = new DocumentWorkflowStateMachine;

        $transition = $machine->transition(DocumentWorkflowStateMachine::MENUNGGU_WAKA, 'setujui');

        $this->assertSame(DocumentWorkflowStateMachine::MENUNGGU_PERSETUJUAN, $transition['state']);
        $this->expectException(ValidationException::class);
        $machine->transition(DocumentWorkflowStateMachine::SELESAI, 'proses');
    }

    public function test_undefined_transitions_are_rejected(): void
    {
        $this->expectException(ValidationException::class);

        (new DocumentWorkflowStateMachine)->transition(DocumentWorkflowStateMachine::DITOLAK, 'kirim');
    }
}
