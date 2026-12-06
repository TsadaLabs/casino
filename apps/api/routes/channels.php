<?php

use Illuminate\Support\Facades\Broadcast;

Broadcast::channel('admin.{id}', function ($user, $id) {
    return $user->role === 'admin' && (int) $user->id === (int) $id;
});

Broadcast::channel('player.{id}', function ($user, $id) {
    return $user->role === 'player' && (int) $user->id === (int) $id;
});

Broadcast::channel('presence.admin', function ($user) {
    if ($user->role !== 'admin') {
        return false;
    }

    return [
        'id' => $user->id,
        'email' => $user->email,
        'role' => $user->role,
    ];
});

Broadcast::channel('presence.player', function ($user) {
    if ($user->role !== 'player') {
        return false;
    }

    return [
        'id' => $user->id,
        'email' => $user->email,
        'role' => $user->role,
    ];
});

Broadcast::channel('frontend.players', function ($user) {
    if (!in_array($user->role, ['player', 'admin'], true)) {
        return false;
    }

    return [
        'id' => $user->id,
        'email' => $user->email,
        'role' => $user->role,
    ];
});

Broadcast::channel('dashboard.events', function ($user) {
    return $user->role === 'admin';
});

Broadcast::channel('App.Models.User.{id}', function ($user, $id) {
    return (int) $user->id === (int) $id;
});
