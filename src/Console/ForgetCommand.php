<?php

declare(strict_types=1);

namespace RefactorCircus\Spotlight\Console;

use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Actions\ForgetUserAction;
use RefactorCircus\Spotlight\Domains\TrackedEvent\Data\ForgetUserData;
use RefactorCircus\Spotlight\Exceptions\SpotlightException;

/**
 * `spotlight:forget`: delete a user's tracked events and ask each
 * destination that can to forget them, through ForgetUserAction (D-017).
 *
 * The user is named by key; their morph type defaults to that of the
 * `users` auth provider's model. Each destination is listed with its
 * outcome, the ones that cannot forget as "not supported". It fails when
 * any destination failed.
 */
final class ForgetCommand extends Command
{
    protected $signature = 'spotlight:forget
        {user : The user\'s key}
        {--type= : The user\'s morph type; the users auth provider\'s model by default}';

    protected $description = 'Delete a user\'s tracked events and ask the destinations to forget them';

    public function handle(ForgetUserAction $action): int
    {
        $type = $this->option('type');
        $type = is_string($type) && $type !== '' ? $type : $this->defaultType();

        if ($type === null) {
            $this->components->error('Name the user\'s morph type with --type: auth.providers.users.model names no model.');

            return self::FAILURE;
        }

        try {
            $result = $action->execute(ForgetUserData::from(['user_type' => $type, 'user_id' => $this->argument('user')]));
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $this->components->error(sprintf('%s: %s', $field, implode(' ', $messages)));
            }

            return self::FAILURE;
        } catch (SpotlightException $e) {
            $this->components->error($e->getMessage());

            return self::FAILURE;
        }

        $this->components->info(sprintf(
            'Deleted %d tracked %s of [%s:%s].',
            $result->deleted,
            $result->deleted === 1 ? 'event' : 'events',
            $result->userType,
            $result->userId,
        ));

        foreach ($result->destinations as $destination => $outcome) {
            $this->components->twoColumnDetail($destination, $outcome);
        }

        return $result->failed() === [] ? self::SUCCESS : self::FAILURE;
    }

    /**
     * The morph type of the `users` auth provider's model, as tracked
     * events of a signed-in user store it.
     */
    private function defaultType(): ?string
    {
        $model = config('auth.providers.users.model');

        return is_string($model) && is_a($model, Model::class, true) ? (new $model)->getMorphClass() : null;
    }
}
