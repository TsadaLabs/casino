<?php

namespace Tests\Contracts;

use App\Models\Rule;
use App\Models\RuleTagOutcome;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserTag;

class AdminTagWriteTest extends AdminReferenceWriteCase
{
    private int $operation = 0;

    private function change(?string $token, string $method, string $route, array $input, int $status): array
    {
        $body = $this->adminRequest($token, $method, $route, $input, $status);
        if (isset($body['data']['id'])) {
            $assignment = isset($body['data']['tag_id']);
            $this->checkTimestamps($assignment ? UserTag::class : Tag::class, $body['data']);
            if ($assignment) {
                $saved = UserTag::findOrFail($body['data']['id']);
                foreach (['assigned_at', 'removed_at'] as $time) {
                    $this->assertSame($saved->$time?->toISOString(), $body['data'][$time]);
                    $body['data'][$time] = $saved->$time !== null;
                }
            }
        }
        $tags = Tag::withTrashed()->orderBy('id')->get()->map(fn ($tag) => [
            $tag->only('id', 'code', 'name', 'description', 'is_active'), $tag->trashed(),
        ])->all();
        $assignments = UserTag::orderBy('id')->get()->map(fn ($row) => [
            $row->except('created_at', 'updated_at', 'assigned_at', 'removed_at'), $row->assigned_at !== null, $row->removed_at !== null,
        ])->all();
        $outcomes = RuleTagOutcome::orderBy('id')->get()->makeHidden(['created_at', 'updated_at'])->toArray();
        $this->recordResults('tags-'.$this->operation++, compact('status', 'body', 'tags', 'assignments', 'outcomes'));

        return $body;
    }

    public function test_tag_restore_and_manual_assignments_preserve_source_and_reject_dependent_deletes(): void
    {
        $player = User::factory()->create(['role' => 'player']);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $token = $admin->createToken('fixture')->plainTextToken;
        $path = 'players/'.$player->id.'/tags';
        $input = ['code' => 'group_a', 'name' => 'Group A', 'description' => 'Initial'];
        $this->change(null, 'POST', 'tags', $input, 401);
        $this->change($player->createToken('fixture')->plainTextToken, 'POST', 'tags', $input, 403);
        $this->change($token, 'POST', 'tags', ['code' => 'Bad-Key'] + $input, 422);
        $id = $this->change($token, 'POST', 'tags', ['is_active' => false] + $input, 201)['data']['id'];
        $params = ['tag_id' => $id];
        $this->change($token, 'POST', $path, $params, 422);
        $this->change($token, 'POST', $path, ['tag_id' => 999999], 422);
        $this->change($token, 'POST', 'tags', $input, 200);
        $this->change($token, 'POST', 'players/'.$admin->id.'/tags', $params, 404);
        $this->change($token, 'POST', $path, $params, 200);
        $this->assertFalse($this->change($token, 'POST', $path, $params, 200)['meta']['applied']);
        $this->change($token, 'DELETE', 'tags/'.$id, [], 422);
        $this->change($token, 'DELETE', $path.'/'.$id, [], 200);
        $this->assertFalse($this->change($token, 'DELETE', $path.'/'.$id, [], 200)['meta']['applied']);
        $rule = Rule::create(['name' => 'Depends', 'code' => 'test.tag', 'entity_type' => 'user', 'trigger_type' => 'manual',
            'conditions_json' => ['enabled' => false], 'is_active' => false]);
        $outcome = RuleTagOutcome::create(['rule_id' => $rule->id, 'tag_id' => $id, 'operation' => 'assign', 'is_active' => true]);
        $this->change($token, 'DELETE', 'tags/'.$id, [], 422);
        $outcome->update(['is_active' => false]);
        $this->change($token, 'DELETE', 'tags/'.$id, [], 200);
        $this->change($token, 'DELETE', 'tags/'.$id, [], 404);
        $this->change($token, 'POST', $path, $params, 422);
        $restored = $this->change($token, 'POST', 'tags', ['code' => 'group_a', 'name' => 'Restored'], 200);
        $this->assertSame($id, $restored['data']['id']);
        $this->change($token, 'POST', $path, $params, 200);
        $this->assertSame(2, UserTag::count());
        $this->assertSame(1, UserTag::whereNull('removed_at')->count());
    }
}
