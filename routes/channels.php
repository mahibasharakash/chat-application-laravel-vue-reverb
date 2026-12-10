<?php

use Illuminate\Support\Facades\Broadcast;
use Illuminate\Support\Facades\DB;

Broadcast::channel('chat.{id}', fn ($user, $id) => (int) $user->id === (int) $id);

Broadcast::channel('online', fn ($user) => ['id' => $user->id, 'name' => $user->name]);

// Only members of a group may listen to it.
Broadcast::channel('group.{groupId}', fn ($user, $groupId) => DB::table('group_user')
    ->where('group_id', $groupId)
    ->where('user_id', $user->id)
    ->exists());
