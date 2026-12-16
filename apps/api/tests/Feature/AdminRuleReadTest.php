<?php

namespace Tests\Feature;

use App\Models\Rule;
use App\Models\RuleExecution;
use App\Models\RuleTagOutcome;
use App\Models\Tag;
use App\Models\User;
use App\Models\UserTag;
use App\Support\Events\EventType;
use PHPUnit\Framework\Attributes\Group;
use Tests\CatalogTestCase;

#[Group('catalog-contract')]
class AdminRuleReadTest extends CatalogTestCase
{
    public function test_rule_and_tag_history_retains_removed_assignments_and_filters_relations(): void
    {
        $base = '/api/admin/';
        $this->getJson($base.'tags')->assertUnauthorized();
        $player = User::factory()->create(['role' => 'player']);
        $admin = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()]);
        $this->withToken($player->createToken('fixture')->plainTextToken);
        $this->getJson($base.'rule-executions')->assertForbidden();
        $this->getJson($base.'players/'.$player->id.'/tags')->assertForbidden();
        $this->app['auth']->forgetGuards();
        $this->withToken($admin->createToken('fixture')->plainTextToken);
        $this->getJson($base.'players/'.$admin->id.'/tags')->assertNotFound();
        $this->getJson($base.'players/999999/tags')->assertNotFound();
        $when = now()->startOfSecond();
        foreach (['second', 'first'] as $i => $code) {
            $tag = Tag::create(['name' => ucfirst($code), 'code' => $code, 'description' => 'Group '.$code, 'is_active' => ! $i]);
            $rule = Rule::create(['name' => 'Rule '.$code, 'code' => 'rule.'.$code, 'priority' => 3, 'entity_type' => 'user',
                'trigger_type' => 'event', 'event_type' => EventType::AUTH_PLAYER_LOGIN, 'is_active' => true, 'cooldown_seconds' => 0,
                'conditions_json' => ['type' => 'event_field', 'params' => ['field' => 'event_type', 'operator' => 'equals', 'value' => EventType::AUTH_PLAYER_LOGIN]]]);
            RuleTagOutcome::create(['rule_id' => $rule->id, 'tag_id' => $tag->id, 'operation' => 'assign', 'is_active' => ! $i]);
            $execution = RuleExecution::create(['rule_id' => $rule->id, 'user_id' => $player->id, 'status' => 'matched',
                'matched_at' => $when, 'dedupe_key' => 'fixture-'.$code, 'context_json' => ['matched' => true]]);
            UserTag::create(['user_id' => $player->id, 'tag_id' => $tag->id, 'assigned_at' => $when, 'source_type' => 'rule',
                'source_id' => $rule->id, 'rule_execution_id' => $execution->id,
                'removed_at' => $i ? $when : null, 'removed_source_type' => $i ? 'manual' : null, 'removed_source_id' => $i ? $admin->id : null]);
        }
        foreach (['tags', 'rules', 'rule-tag-outcomes', 'user-tags', 'rule-executions'] as $route) {
            $url = $base.$route.'?per_page=1';
            $first = $this->getJson($url)->assertOk()->assertJsonCount(1, 'data');
            $next = $this->getJson($url.'&cursor='.$first->json('meta.next_cursor'))->assertOk();
            $this->assertNotSame($first->json('data.0.id'), $next->json('data.0.id'));
            $this->getJson($url.'&cursor='.$next->json('meta.prev_cursor'))->assertOk()->assertJsonPath('data.0.id', $first->json('data.0.id'));
            $this->getJson($base.$route.'?search=FIRST')->assertOk()->assertJsonCount(1, 'data');
        }
        $this->getJson($base.'players/'.$player->id.'/tags')->assertOk()->assertJsonCount(1, 'data')->assertJsonPath('data.0.tag.code', 'second');
        $this->getJson($base.'tags?is_active=0&search='.$tag->id)->assertOk()->assertJsonPath('data.0.code', 'first');
        $this->getJson($base.'tags?is_active=no')->assertUnprocessable();
        $this->getJson($base.'rules?trigger_type=event&entity_type=user&is_active=1')->assertOk()->assertJsonCount(2, 'data');
        $this->getJson($base.'rules/'.$rule->id)->assertOk()->assertJsonPath('data.conditions_json.type', 'event_field');
        $this->getJson($base.'rule-tag-outcomes?operation=assign&rule_id='.$rule->id)->assertOk()->assertJsonPath('data.0.tag.is_active', false);
        $this->getJson($base.'user-tags?is_active=0&source_type=manual&rule_execution_id='.$execution->id)->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($base.'user-tags?tag_id=999999')->assertUnprocessable();
        $this->getJson($base.'rule-executions?from=2000-01-01&to=2099-01-01&status=matched&user_id='.$player->id)->assertOk()->assertJsonCount(2, 'data');
        $rule->delete();
        $tag->delete();
        $this->getJson($base.'rules/'.$rule->id)->assertNotFound();
        $this->getJson($base.'tags')->assertOk()->assertJsonCount(1, 'data');
        $this->getJson($base.'user-tags?tag_id='.$tag->id)->assertOk()->assertJsonPath('data.0.tag', null);
        $this->getJson($base.'rule-executions?rule_id='.$rule->id)->assertOk()->assertJsonPath('data.0.rule', null);
    }
}
