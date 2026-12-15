<?php

namespace App\Services;

use JsonException;

class UpdateAgent
{
    public function isOwner(int $id): bool
    {
        $owner = @file_get_contents(config('updates.directory').'/owner');

        return $owner !== false && trim($owner) === (string) $id;
    }

    public function send(array $command): ?array
    {
        $socket = @stream_socket_client('unix://'.config('updates.directory').'/updater.sock', $errno, $error, 2);
        if (! $socket) {
            return null;
        }

        try {
            stream_set_timeout($socket, 4);
            $payload = json_encode($command, JSON_THROW_ON_ERROR)."\n";
            if (@fwrite($socket, $payload) !== strlen($payload)) {
                return null;
            }

            $reply = json_decode((string) fgets($socket, 131072), true, 12, JSON_THROW_ON_ERROR);
            if (isset($reply['error'])) {
                abort(409, $reply['error']);
            }

            return $reply['data'] ?? null;
        } catch (JsonException) {
            return null;
        } finally {
            fclose($socket);
        }
    }
}
