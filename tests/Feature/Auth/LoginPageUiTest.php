<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/** The login page only: markup, accessibility, language and direction. Authentication itself is tested elsewhere. */
class LoginPageUiTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_arabic_page_is_right_to_left_and_adapts_to_small_screens(): void
    {
        $this->withSession(['locale' => 'ar'])->get(route('login'))->assertOk()
            ->assertSee('dir="rtl"', false)
            ->assertSee('lang="ar"', false)
            ->assertSee('width=device-width', false)
            ->assertSee('w-full max-w-md', false)
            ->assertSee(__('login_ui.show_password', [], 'ar'));
    }

    public function test_the_english_page_is_left_to_right(): void
    {
        $this->withSession(['locale' => 'en'])->get(route('login'))->assertOk()
            ->assertSee('dir="ltr"', false)
            ->assertSee(__('login_ui.show_password', [], 'en'));
    }

    public function test_the_fields_are_labelled_required_and_have_the_right_autocomplete(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('for="email"', false)
            ->assertSee('for="password"', false)
            ->assertSee('autocomplete="username"', false)
            ->assertSee('autocomplete="current-password"', false)
            ->assertSee('aria-required="true"', false)
            ->assertSee('name="remember"', false)
            ->assertSee(route('password.request'), false);
    }

    public function test_the_password_toggle_and_the_loading_state_are_wired(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertSee('aria-controls="password"', false)
            ->assertSee(':aria-pressed', false)
            ->assertSee(':disabled="loading"', false)
            ->assertSee('@submit="loading = true"', false)
            ->assertSee(__('login_ui.signing_in'));
    }

    public function test_a_clean_page_has_no_error_summary_and_no_invalid_fields(): void
    {
        $this->get(route('login'))->assertOk()
            ->assertDontSee('id="login-errors"', false)
            ->assertDontSee('aria-invalid', false);
    }

    public function test_empty_submission_shows_the_messages_and_marks_both_fields_invalid(): void
    {
        $page = $this->withSession(['locale' => 'ar'])->from(route('login'))->followingRedirects()
            ->post(route('login.store'), [])->assertOk();

        $page->assertSee('id="login-errors"', false)
            ->assertSee('role="alert"', false)
            ->assertSee(__('login_ui.errors_title', [], 'ar'))
            ->assertSee(trans('requests.login', [], 'ar')['email.required'])
            ->assertSee(trans('requests.login', [], 'ar')['password.required']);

        $this->assertSame(2, substr_count($page->getContent(), 'aria-invalid="true"'));
        $this->assertSame(2, substr_count($page->getContent(), 'aria-describedby="login-errors"'));
    }

    public function test_wrong_credentials_mark_the_email_field_and_keep_what_was_typed(): void
    {
        $page = $this->withSession(['locale' => 'en'])->from(route('login'))->followingRedirects()
            ->post(route('login.store'), ['email' => 'nobody@example.test', 'password' => 'wrong-password'])->assertOk();

        $page->assertSee('id="login-errors"', false)
            ->assertSee(__('auth.failed', [], 'en'))
            ->assertSee('value="nobody@example.test"', false)
            ->assertDontSee('wrong-password');

        $this->assertSame(1, substr_count($page->getContent(), 'aria-invalid="true"'));
    }

    public function test_demo_accounts_and_the_demo_password_are_hidden_unless_explicitly_enabled(): void
    {
        config(['demo.enabled' => false]);

        $page = $this->get(route('login'))->assertOk()->assertDontSee(__('demo.title'));

        foreach (config('demo.accounts') as $account) {
            $page->assertDontSee($account['email']);
        }

        $page->assertDontSee('<code>'.config('demo.password').'</code>', false);
    }

    public function test_the_two_login_ui_language_files_have_the_same_keys(): void
    {
        $ar = require lang_path('ar/login_ui.php');
        $en = require lang_path('en/login_ui.php');

        $this->assertSame(array_keys($en), array_keys($ar));

        foreach ($en as $key => $text) {
            $this->assertNotSame('', trim($text), $key);
            $this->assertNotSame('', trim($ar[$key]), $key);
        }
    }

    public function test_the_login_view_has_no_blade_comments_and_no_unescaped_output(): void
    {
        $code = File::get(resource_path('views/auth/login.blade.php'));

        $this->assertStringNotContainsString('{{--', $code);
        $this->assertStringNotContainsString('{!!', $code);
    }
}
