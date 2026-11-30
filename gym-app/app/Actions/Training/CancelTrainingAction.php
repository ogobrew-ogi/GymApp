<?php

declare(strict_types=1);

namespace App\Actions\Training;

use App\Models\Training;
use App\Models\User;
use App\Services\PushNotifier;
use App\Services\TrainingLifecycleService;
use Illuminate\Support\Facades\Gate;

final class CancelTrainingAction
{
    public function __construct(
        private readonly TrainingLifecycleService $lifecycle,
        private readonly PushNotifier $push,
    ) {}

    public function execute(User $actor, Training $training): Training
    {
        Gate::forUser($actor)->authorize('cancel', $training);

        $cancelled = $this->lifecycle->cancel($training);

        // Everyone who had a seat hears about it — except whoever cancelled.
        $this->push->notifyUsers(
            $cancelled->trainingParticipants()->where('user_id', '!=', $actor->id)->pluck('user_id'),
            'Training cancelled',
            $cancelled->whenLabel().' was cancelled.',
            route('trainings.show', $cancelled, absolute: false),
        );

        return $cancelled;
    }
}
