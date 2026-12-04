<?php

namespace Tests\Feature\Auth;

use App\Providers\AppServiceProvider;
use Tests\TestCase;

class ReviewUrlTest extends TestCase
{
    public function test_private_review_guest_redirect_uses_canonical_https_origin(): void
    {
        $variables = [
            'CODESPACES' => 'true',
            'MUZIK_ADM08_CONTAINER' => '1',
            'CODESPACE_NAME' => 'synthetic-review',
            'GITHUB_CODESPACES_PORT_FORWARDING_DOMAIN' => 'app.github.dev',
        ];
        $previous = [];

        foreach ($variables as $key => $value) {
            $previous[$key] = getenv($key);
            putenv($key.'='.$value);
        }

        try {
            config(['app.url' => 'https://synthetic-review-8000.app.github.dev', 'app.debug' => false, 'session.secure' => true]);
            $this->app->instance('env', 'local');
            (new AppServiceProvider($this->app))->boot();

            $this->get('http://localhost:8000/admin/catalog')
                ->assertRedirect('https://synthetic-review-8000.app.github.dev/login');
        } finally {
            foreach ($previous as $key => $value) {
                putenv($value === false ? $key : $key.'='.$value);
            }
        }
    }
}
