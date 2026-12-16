<?php

namespace Tests\Contracts;

use App\Models\FooterLink;
use App\Models\User;

class AdminFooterWriteTest extends AdminReferenceWriteCase
{
    protected const RESOURCE = 'settings/footer';

    protected function relatedState(): array
    {
        return ['links' => FooterLink::orderBy('id')->get()->makeHidden(['created_at', 'updated_at'])->toArray()];
    }

    public function test_admin_footer_validates_localized_targets_and_section_membership(): void
    {
        $player = User::factory()->create(['role' => 'player'])->createToken('fixture')->plainTextToken;
        $token = User::factory()->create(['role' => 'admin', 'email_verified_at' => now()])->createToken('fixture')->plainTextToken;
        $input = ['title' => ['en' => ' Help ', 'fr' => 'Aide']];
        $this->mutate($player, 'POST', null, $input, 403, '/sections');
        $this->mutate($token, 'POST', null, ['title' => []], 422, '/sections');
        $first = $this->mutate($token, 'POST', null, $input, 201, '/sections')['id'];
        $second = $this->mutate($token, 'POST', null, ['title' => ['en' => 'About']], 201, '/sections')['id'];
        $this->mutate($token, 'POST', null, ['section_ids' => [$second, $first]], 200, '/sections/reorder');
        $links = '/sections/'.$first.'/links';
        $internal = ['label' => ['en' => 'About'], 'link_type' => 'internal', 'target' => ['en' => 'about']];
        $this->mutate($token, 'POST', null, ['link_type' => 'external'] + $internal, 422, $links);
        $this->mutate($token, 'POST', null, ['link_type' => 'email'] + $internal, 422, $links);
        $a = $this->mutate($token, 'POST', null, $internal, 201, $links);
        $this->assertSame('/about', $a['target']['en']);
        $email = ['label' => ['en' => 'Support'], 'link_type' => 'email', 'target' => ['en' => 'mailto:help@example.test']];
        $b = $this->mutate($token, 'POST', null, $email, 201, $links);
        $this->assertSame('help@example.test', $b['target']['en']);
        $other = $this->mutate($token, 'POST', null, $internal, 201, '/sections/'.$second.'/links');
        $this->mutate($token, 'POST', null, ['link_ids' => [$other['id'], $a['id']]], 422, $links.'/reorder');
        $this->mutate($token, 'POST', null, ['link_ids' => [$b['id'], $a['id']]], 200, $links.'/reorder');
        $this->mutate($token, 'PUT', null, ['link_type' => 'external', 'target' => ['en' => 'https://example.test/help'],
            'is_active' => false] + $internal, 200, '/links/'.$a['id']);
        $section = $this->mutate($token, 'PUT', null, ['is_active' => false] + $input, 200, '/sections/'.$first);
        $this->assertSame($b['id'], $section['links'][0]['id']);
        $this->mutate($token, 'DELETE', null, [], 200, '/links/'.$a['id']);
        $this->mutate($token, 'DELETE', null, [], 200, '/sections/'.$first);
        $this->assertSame([$other['id']], FooterLink::pluck('id')->all());
        $this->mutate($token, 'DELETE', null, [], 404, '/sections/'.$first);
    }
}
