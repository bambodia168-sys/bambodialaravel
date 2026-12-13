<?php

namespace App\Support;

use App\Models\{ContractMessage, EmailDelivery, FreelanceContract, JobProposal, MilestoneReview, ServiceInquiryMessage, User};

/** Specialize one existing notice, never both legacy and specialized email. */
final class CollaborationEmails
{
    public const EVENTS = [
        'job.proposal.submitted', 'job.proposal.shortlisted', 'job.proposal.declined',
        'inquiry.customer_message', 'inquiry.freelancer_message',
        'contract.customer_message', 'contract.freelancer_message',
        'contract.milestone.accepted', 'contract.milestone.revision_requested',
    ];

    public static function select(string $event): ?string
    {
        return in_array($event, self::EVENTS, true) && (EmailOutbox::template($event)['enabled'] ?? false) ? $event : null;
    }

    public static function proposalSubmitted(JobProposal $proposal): void
    {
        if ($proposal->status !== 'submitted') return;
        EmailOutbox::queue(self::EVENTS[0], (int)$proposal->freelancer_id, 'proposal-'.$proposal->id,
            ['source_id'=>(int)$proposal->id], route('jobs.applied', absolute:false));
    }

    public static function routeAllowed(string $event, string $name): bool
    {
        return match ($event) {
            'job.proposal.submitted', 'job.proposal.shortlisted', 'job.proposal.declined' => $name === 'jobs.applied',
            'inquiry.customer_message' => in_array($name, ['inquiries.show', 'studio.inquiries'], true),
            'inquiry.freelancer_message' => in_array($name, ['inquiries.show', 'account.inquiries'], true),
            default => in_array($name, ['contracts.show', 'contracts.index'], true),
        };
    }

    public static function stillApplies(EmailDelivery $delivery, User $recipient): bool
    {
        $event = $delivery->event;
        $id = $delivery->context['source_id'] ?? null;
        if (! in_array($event, self::EVENTS, true) || !is_int($id) || $id <= 0
            || $delivery->email_campaign_id !== null || (int)$delivery->user_id !== (int)$recipient->id
            || $recipient->account_status !== 'active' || !$recipient->hasVerifiedEmail()) return false;
        $path = $delivery->context['target_path'] ?? null;

        if (str_starts_with($event, 'job.proposal.')) {
            $proposal = JobProposal::query()->find($id);
            return $proposal && $recipient->role === 'freelancer' && (int)$proposal->freelancer_id === (int)$recipient->id
                && $event === 'job.proposal.'.$proposal->status && $path === route('jobs.applied', absolute:false);
        }

        if (str_starts_with($event, 'inquiry.')) {
            $message = ServiceInquiryMessage::query()->with('inquiry')->find($id);
            $inquiry = $message?->inquiry;
            if (!$inquiry || ($inquiry->marketplace_order_id !== null && !$inquiry->hasVerifiedOrder())) return false;
            $customer = $event === 'inquiry.customer_message';
            return (int)$message->sender_id === (int)($customer ? $inquiry->client_id : $inquiry->creator_id)
                && (int)$recipient->id === (int)($customer ? $inquiry->creator_id : $inquiry->client_id)
                && (int)$message->sender_id !== (int)$recipient->id && $path === '/inquiries/'.$inquiry->id;
        }

        if (str_starts_with($event, 'contract.milestone.')) {
            $review = MilestoneReview::query()->with('submission.milestone.contract')->find($id);
            $submission = $review?->submission;
            $milestone = $submission?->milestone;
            $contract = $milestone?->contract;
            return $contract && $contract->status !== 'draft' && $recipient->role === 'freelancer'
                && (int)$recipient->id === (int)$contract->freelancer_id
                && (int)$submission->submitted_by === (int)$recipient->id
                && (int)$review->reviewed_by === (int)$contract->client_id
                && $event === 'contract.milestone.'.$review->decision
                && $milestone->status === $review->decision
                && (int)$milestone->submissions()->max('id') === (int)$submission->id
                && $path === '/contracts/'.$contract->public_id;
        }

        $message = ContractMessage::query()->find($id);
        $contract = $message ? FreelanceContract::query()->find($message->freelance_contract_id) : null;
        if (!$contract || $contract->status === 'draft') return false;
        $customer = $event === 'contract.customer_message';
        return (int)$message->sender_id === (int)($customer ? $contract->client_id : $contract->freelancer_id)
            && (int)$recipient->id === (int)($customer ? $contract->freelancer_id : $contract->client_id)
            && (int)$message->sender_id !== (int)$recipient->id && $path === '/contracts/'.$contract->public_id;
    }
}
