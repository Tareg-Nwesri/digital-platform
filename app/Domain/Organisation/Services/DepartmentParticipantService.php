<?php

namespace App\Domain\Organisation\Services;

use App\Domain\Access\Models\Invitation;
use App\Domain\Access\Notifications\SetPasswordNotification;
use App\Domain\Organisation\Models\Department;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;

/**
 * "Add participant" (LLD 02 §6a): put an existing account straight into a
 * department, or create the account for someone new and e-mail them a link
 * to choose their password. Pending invitations for the person are revoked.
 */
final class DepartmentParticipantService
{
    public function __construct(private readonly DepartmentService $departments) {}

    /**
     * @param  array{user_id?: int|null, name_en?: string|null, name_ar?: string|null, email?: string|null}  $person
     * @return array{user: User, created: bool}
     */
    public function add(Department $department, array $person, bool $isAdmin, User $by): array
    {
        $result = DB::transaction(function () use ($department, $person, $isAdmin, $by): array {
            $email = filled($person['email'] ?? null) ? Str::lower(trim((string) $person['email'])) : null;

            $user = filled($person['user_id'] ?? null)
                ? User::query()->findOrFail($person['user_id'])
                : User::query()->where('email', $email)->first();

            $created = false;

            if ($user === null) {
                $user = User::query()->create([
                    'name_en' => trim((string) $person['name_en']),
                    'name_ar' => filled($person['name_ar'] ?? null) ? trim((string) $person['name_ar']) : null,
                    'email' => $email,
                    'password' => Str::password(32),
                    'can_login' => true,
                    'is_active' => true,
                ]);
                $created = true;
            }

            $this->departments->addMember($department, $user, $isAdmin, $by);

            if ($user->email !== null) {
                Invitation::query()->pending()
                    ->where('workspace_id', $department->workspace_id)
                    ->where('email', Str::lower($user->email))
                    ->update(['revoked_at' => now()]);
            }

            if ($created) {
                activity('access')->performedOn($user)->causedBy($by)
                    ->withProperties(['department_id' => $department->getKey()])
                    ->event('user.created')->log('Account created for a department participant');
            }

            return ['user' => $user, 'created' => $created];
        });

        if ($result['created']) {
            $token = Password::broker()->createToken($result['user']);
            $result['user']->notifyNow(new SetPasswordNotification($token, (string) $department->localized('name')));
        }

        return $result;
    }
}
