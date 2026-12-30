<?php

declare(strict_types=1);

use App\Modules\Access\Models\Role;
use App\Modules\Access\Models\User;
use App\Modules\Access\Services\RecordEdits;
use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('App.Models.User.{id}', fn ($user, $id) => (int) $user->id === (int) $id);

// Quien puede editar a alguien, o un rol, ve quién más lo tiene abierto.
Broadcast::channel('access.user.{record}', fn (User $user, User $record): array|false => RecordEdits::join($user, $record));
Broadcast::channel('access.role.{record}', fn (User $user, Role $record): array|false => RecordEdits::join($user, $record));
