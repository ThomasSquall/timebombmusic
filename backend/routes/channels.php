<?php

use App\Models\Thread;
use Illuminate\Support\Facades\Broadcast;

/*
|--------------------------------------------------------------------------
| Broadcast Channels
|--------------------------------------------------------------------------
|
| Here you may register all the event broadcasting channels that your
| application supports. The given channel authorization callbacks are
| used to check if an authenticated user can listen to the channel.
|
*/

// private-thread.{id}: only participants of the thread may subscribe.
// The JWT ("api") guard is used explicitly so authorization doesn't depend on the default guard.
Broadcast::channel('thread.{id}', function ($user, $id) {
    return $user !== null && Thread::userParticipates($id, $user->getAuthIdentifier());
}, ['guards' => ['api']]);
