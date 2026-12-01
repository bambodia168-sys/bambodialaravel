<?php

namespace App\Support\Contracts;

use App\Models\AuditEvent;
use App\Models\FreelanceContract;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Shared native draft-only milestone mutations; no participant notifications. */
final class DraftMilestoneService
{
    public function change(User $actor, int $contractId, int $milestoneId, ?array $fields, ?Request $request = null): array
    {
        return DB::transaction(function () use ($actor, $contractId, $milestoneId, $fields, $request): array {
            $contract = FreelanceContract::query()->whereKey($contractId)->where('client_id', $actor->id)
                ->lockForUpdate()->first();
            abort_unless($contract, 404);
            abort_unless(in_array($actor->role, ['customer', 'subscriber', 'super_admin'], true)
                && $actor->account_status === 'active', 403);
            abort_unless($contract->status === 'draft' && $contract->offered_at === null, 409);
            $milestones = $contract->milestones()->lockForUpdate()->get();
            $milestone = $milestones->firstWhere('id', $milestoneId);
            abort_unless($milestone, 404);
            abort_unless($milestone->status === 'planned' && $milestone->accepted_at === null
                && ! $milestone->submissions()->exists(), 409);

            if ($fields === null) {
                $milestone->delete();
                AuditEvent::record('contract.milestone.removed', $actor, $request);
                return ['milestone_id' => $milestoneId, 'status' => 'deleted'];
            }

            if (array_diff(array_keys($fields), ['title', 'description', 'amount', 'due_on'])) {
                throw ValidationException::withMessages(['arguments' => 'Unsupported milestone fields.']);
            }
            $data = Validator::make($fields, [
                'title' => ['required', 'string', 'min:5', 'max:180'],
                'description' => ['required', 'string', 'min:30', 'max:4000'],
                'amount' => ['required', 'string', 'regex:/^(0|[1-9][0-9]{0,9})(\.[0-9]{1,2})?$/D'],
                'due_on' => ['present', 'nullable', 'string', 'date_format:Y-m-d', 'after_or_equal:today'],
            ])->validate();
            $allocated = $milestones->reject(fn ($m) => (int) $m->id === $milestoneId)
                ->sum(fn ($m) => self::cents((string) $m->amount));
            if ($allocated + self::cents($data['amount']) > self::cents((string) $contract->agreed_budget)) {
                throw ValidationException::withMessages(['amount' => 'Milestone allocation exceeds the draft contract budget.']);
            }
            $milestone->update($data);
            AuditEvent::record('contract.milestone.updated', $actor, $request);

            return ['milestone_id' => $milestoneId, 'status' => 'planned'];
        }, 3);
    }

    private static function cents(string $amount): int
    {
        [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');
        return (int) $whole * 100 + (int) str_pad($fraction, 2, '0');
    }
}
