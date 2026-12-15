<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Services\UpdateAgent;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

class AdminUpdateController extends Controller
{
    public function __invoke(Request $request, UpdateAgent $agent, string $action = 'status'): JsonResponse
    {
        $user = $request->user();
        abort_unless($user->hasVerifiedEmail(), 403);
        $current = config('updates.version');
        $enabled = config('updates.managed') && ! config('app.demo_mode_enabled');
        $owner = $enabled && $agent->isOwner($user->id);
        $command = ['action' => $action, 'actor' => $user->id, 'current' => $current];

        if ($action !== 'status') {
            abort_unless($enabled && ($action === 'check' || $owner), 403);
            if ($action === 'prepare') {
                $command += $request->validate(['id' => ['required', 'string', 'regex:/\A[a-f0-9]{64}\z/']]);
            }
            if (in_array($action, ['install', 'cancel'], true)) {
                $request->validate(['password' => ['required', 'string', 'max:255']]);
                if (! Hash::check($request->input('password'), $user->password)) {
                    throw ValidationException::withMessages(['password' => 'The password is incorrect.']);
                }
                if ($action === 'install') {
                    $command += $request->validate([
                        'plan' => ['required', 'string', 'regex:/\A[a-f0-9]{48}\z/'],
                        'at' => ['nullable', 'integer'],
                    ]);
                }
            }
        }

        $state = $enabled ? $agent->send($command) : null;
        abort_if(! $state && $action !== 'status', 503, 'The updater is unavailable. Check status before retrying.');

        $release = $state['release'] ?? null;
        $stable = is_string($current) && preg_match('/\Av\d+\.\d+\.\d+\z/', $current);
        $available = $stable && $release && version_compare(substr($release['version'], 1), substr($current, 1), '>');
        $compatible = $available && $release['verified'] && $release['compatible']
            && version_compare(substr($current, 1), substr($release['minimum'], 1), '>=');

        return response()->json(['data' => [
            'current' => $current,
            'phase' => $state['phase'] ?? ($enabled ? 'offline' : 'disabled'),
            'checked_at' => $state['checked_at'] ?? null,
            'error' => $state['error'] ?? null,
            'owner' => $owner,
            'available' => $available,
            'compatible' => $compatible,
            'release' => $release ? Arr::only($release, ['version', 'verified', 'id', 'notes', 'minimum']) : null,
            'plan' => $owner && ($state['current'] ?? null) === $current ? ($state['plan'] ?? null) : null,
            'migrations' => $state['migrations'] ?? null,
            'scheduled_at' => $state['scheduled_at'] ?? null,
            'history' => $state['history'] ?? [],
        ]], $action === 'status' ? 200 : 202)->header('Cache-Control', 'private, no-store');
    }
}
