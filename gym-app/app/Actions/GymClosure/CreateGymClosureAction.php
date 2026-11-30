<?php

declare(strict_types=1);

namespace App\Actions\GymClosure;

use App\DTOs\GymClosureData;
use App\Models\GymClosure;
use App\Models\Training;
use App\Models\User;
use App\Services\GymClosureService;
use App\Services\PushNotifier;
use App\Services\TrainingLifecycleService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;

final class CreateGymClosureAction
{
    public function __construct(
        private readonly GymClosureService $closures,
        private readonly TrainingLifecycleService $lifecycle,
        private readonly PushNotifier $push,
    ) {}

    /**
     * @return array{closure: GymClosure, cancelledCount: int}
     */
    public function execute(User $admin, GymClosureData $data): array
    {
        Gate::forUser($admin)->authorize('create', GymClosure::class);

        $this->closures->assertValidWindow($data);

        $result = DB::transaction(function () use ($admin, $data): array {
            $closure = GymClosure::query()->create([
                'starts_at' => $data->startsAt,
                'ends_at' => $data->endsAt,
                'reason' => $data->reason,
                'note' => $data->note,
                'created_by' => $admin->id,
            ]);

            // Cancellation happens atomically with closure creation, not
            // as a background job (Domain Model Spec §5). Each training
            // is cancelled through the same TrainingLifecycleService
            // method an owner-initiated cancel would use — no duplicated
            // cancellation logic.
            $affected = $this->closures->findAffectedScheduledTrainings($data);

            foreach ($affected as $training) {
                $this->lifecycle->cancel($training);
            }

            $cancelledCount = $affected->count();

            // Plain application log, not a domain/audit table (accepted
            // recommendation, Architecture Spec §12 / Domain Model §11.6).
            Log::info('Gym closure created; scheduled trainings cancelled.', [
                'closure_id' => $closure->id,
                'created_by' => $admin->id,
                'cancelled_training_ids' => $affected->pluck('id')->all(),
                'cancelled_count' => $cancelledCount,
            ]);

            return [
                'closure' => $closure,
                'cancelledCount' => $cancelledCount,
                'cancelledIds' => $affected->pluck('id')->all(),
            ];
        });

        $this->notifyParticipants($admin, $result['cancelledIds']);

        return ['closure' => $result['closure'], 'cancelledCount' => $result['cancelledCount']];
    }

    /**
     * One message per member, however many of their trainings fell inside
     * the closure. The admin who closed the gym is not notified.
     *
     * @param  list<int>  $trainingIds
     */
    private function notifyParticipants(User $admin, array $trainingIds): void
    {
        if ($trainingIds === []) {
            return;
        }

        $trainings = Training::query()->whereKey($trainingIds)->with('trainingParticipants')->get();

        $perUser = [];
        foreach ($trainings as $training) {
            foreach ($training->trainingParticipants as $participant) {
                if ($participant->user_id !== $admin->id) {
                    $perUser[$participant->user_id][] = $training;
                }
            }
        }

        // Group users who get the same text, so each message goes out once.
        $byMessage = [];
        foreach ($perUser as $userId => $userTrainings) {
            $body = count($userTrainings) === 1
                ? 'Your training on '.$userTrainings[0]->whenLabel().' was cancelled.'
                : count($userTrainings).' of your trainings were cancelled.';
            $byMessage[$body][] = $userId;
        }

        foreach ($byMessage as $body => $userIds) {
            $this->push->notifyUsers($userIds, 'Gym closed', $body, route('trainings.index', absolute: false));
        }
    }
}
