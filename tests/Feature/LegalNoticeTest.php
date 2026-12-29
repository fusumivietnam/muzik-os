<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class LegalNoticeTest extends TestCase
{
    use RefreshDatabase;

    public function test_unapproved_notices_and_links_are_hidden(): void
    {
        config(['legal.notices.privacy' => [
            'approved' => false,
            'title' => 'SYNTHETIC private draft',
            'version' => 'test',
            'effectiveDate' => '2026-01-01',
            'paragraphs' => ['SYNTHETIC unpublished content'],
        ]]);

        foreach (['privacy', 'terms', 'rights'] as $key) {
            $this->get('/'.$key)->assertNotFound();
            $this->call('HEAD', '/'.$key)->assertNotFound();
        }

        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('discovery/index')
            ->has('legalLinks', 0)
            ->missing('notice'))
            ->assertDontSee('SYNTHETIC unpublished content');
    }

    public function test_only_complete_approved_notices_are_rendered_as_allowlisted_props(): void
    {
        config(['legal.notices' => [
            'privacy' => [
                'approved' => true,
                'title' => 'SYNTHETIC privacy notice',
                'version' => 'test-1',
                'effectiveDate' => '2026-01-01',
                'paragraphs' => ['SYNTHETIC paragraph'],
                'internal' => 'SYNTHETIC private metadata',
            ],
            'terms' => ['approved' => true, 'title' => 'Incomplete'],
            'rights' => ['approved' => 'true'],
            'unknown' => ['approved' => true],
        ]]);

        $this->get('/privacy')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('discovery/legal')
            ->where('notice.title', 'SYNTHETIC privacy notice')
            ->where('notice.version', 'test-1')
            ->where('notice.effectiveDate', '2026-01-01')
            ->where('notice.paragraphs', ['SYNTHETIC paragraph'])
            ->missing('notice.internal')
            ->missing('notice.approved')
            ->where('legalLinks', [['href' => '/privacy', 'label' => 'Privacy']]))
            ->assertDontSee('SYNTHETIC private metadata');
        $this->call('HEAD', '/privacy')->assertOk();
        $this->get('/terms')->assertNotFound();
        $this->get('/rights')->assertNotFound();
        $this->get('/unknown')->assertNotFound();
        $this->post('/privacy')->assertStatus(405);
        $this->get('/')->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('legalLinks', [['href' => '/privacy', 'label' => 'Privacy']])
            ->missing('notice'));
    }
}
