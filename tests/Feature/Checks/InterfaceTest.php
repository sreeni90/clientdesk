<?php

namespace Tests\Feature\Checks;

use App\Enums\Role;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * S-T08 (markup part): every page has a skip link and a viewport, every form
 * control has a label, and navigation works without a mouse or scripts.
 * The 360 px browser pass is recorded in docs/CHECKS.md.
 */
class InterfaceTest extends TestCase
{
    use RefreshDatabase;

    private function assertAccessibleMarkup(string $html, string $page): void
    {
        $this->assertStringContainsString('href="#main"', $html, "$page has a skip link");
        $this->assertStringContainsString('id="main"', $html, "$page has a main landmark");
        $this->assertStringContainsString('name="viewport" content="width=device-width, initial-scale=1"', $html, "$page sets the viewport");

        $dom = new \DOMDocument;
        @$dom->loadHTML($html);
        $xpath = new \DOMXPath($dom);
        foreach ($xpath->query('//input[not(@type="hidden") and not(@type="submit")] | //select | //textarea') as $control) {
            $id = $control->getAttribute('id');
            $labelled = $id !== '' && $xpath->query("//label[@for='$id']")->length > 0;
            $this->assertTrue($labelled || $control->hasAttribute('aria-label'), "$page: control {$control->getAttribute('name')}{$control->getAttribute('wire:model')} has a label");
        }
        foreach ($xpath->query('//button') as $button) {
            $this->assertNotSame('', trim($button->textContent), "$page: buttons have visible text");
        }
    }

    public function test_guest_pages_are_labelled(): void
    {
        foreach (['/', '/login', '/forgot-password'] as $url) {
            $this->assertAccessibleMarkup($this->get($url)->assertOk()->getContent(), $url);
        }
    }

    public function test_workspace_pages_are_labelled_and_navigable_with_long_labels(): void
    {
        $long = str_repeat('Extraordinarily long workspace name ', 4);
        $workspace = Workspace::factory()->create(['name' => trim($long)]);
        $owner = $workspace->owner;
        $owner->forceFill(['name' => str_repeat('Name', 30), 'is_operator' => true])->save();
        $this->memberOf($workspace, Role::Manager, ['email' => str_repeat('a', 60).'@example.com']);

        $pages = [
            route('workspaces.show', $workspace->slug),
            route('workspaces.members', $workspace->slug),
            route('workspaces.settings', $workspace->slug),
            route('files.index', $workspace->slug),
            route('activity.index', $workspace->slug),
            route('profile.edit'),
            route('operator.show'),
        ];

        foreach ($pages as $url) {
            $html = $this->actingAs($owner)->get($url)->assertOk()->getContent();
            $this->assertAccessibleMarkup($html, $url);
            // Mobile menu is a native disclosure; long text wraps instead of overflowing.
            $this->assertStringContainsString('<details class="w-full sm:hidden" id="mobile-nav">', $html);
            $this->assertStringContainsString('break-words', $html);
            $this->assertStringContainsString('aria-current="page"', $html, "$url marks the current page");
        }
    }

    public function test_errors_are_announced_and_linked_to_fields(): void
    {
        $user = User::factory()->create();
        $html = $this->actingAs($user)->followingRedirects()->from('/profile')
            ->put('/profile', ['name' => '', 'email' => 'not-an-email', 'timezone' => 'UTC', 'theme' => 'system'])
            ->getContent();

        $this->assertStringContainsString('role="alert"', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('aria-describedby="field-name-error"', $html);
    }

    public function test_a_field_with_help_keeps_its_help_when_it_shows_an_error(): void
    {
        $user = User::factory()->create();
        $html = $this->actingAs($user)->followingRedirects()->from('/profile')
            ->put('/profile/password', ['current_password' => 'password', 'password' => 'short', 'password_confirmation' => 'short'])
            ->getContent();

        // One attribute naming both, not two attributes (browsers keep only the first).
        $this->assertStringContainsString('aria-describedby="field-password-error field-password-help"', $html);
        $this->assertSame(1, substr_count($html, 'id="field-password"'));
        $this->assertDoesNotMatchRegularExpression('/id="field-password"[^>]*aria-describedby="[^"]*"[^>]*aria-describedby=/s', $html);
    }

    public function test_dark_theme_choice_is_applied_before_paint(): void
    {
        $user = User::factory()->create(['theme' => 'dark']);
        $this->actingAs($user)->get('/profile')->assertSee('var theme = "dark"', false);
    }
}
