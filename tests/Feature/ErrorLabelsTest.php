<?php

namespace Arhx\Improveme\Tests\Feature;

use Arhx\Improveme\Tests\TestCase;
use Illuminate\Support\Facades\Route;

class ErrorLabelsTest extends TestCase
{
    /** Failure-specific labels the widget shows instead of the generic error. */
    private const KEYS = ['error', 'error_session', 'error_too_large', 'error_rate_limit', 'error_network'];

    public function test_config_ships_a_default_for_every_error_label(): void
    {
        $labels = config('improveme.widget.labels');

        foreach (self::KEYS as $key) {
            $this->assertArrayHasKey($key, $labels);
            $this->assertNotSame('', trim((string) $labels[$key]), "Empty label: $key");
        }
    }

    public function test_widget_js_has_a_fallback_for_every_error_label_and_maps_statuses(): void
    {
        $js = $this->get(route('improveme.widget'))->assertOk()->getContent();

        foreach (self::KEYS as $key) {
            // Default in the L = Object.assign({...}) block and used somewhere.
            $this->assertMatchesRegularExpression('/^\s+'.$key.':\s*\'/m', $js, "No JS default for $key");
            $this->assertStringContainsString('L.'.$key, $js, "Label $key is never shown");
        }

        foreach (['401', '419', '413', '422', '429'] as $status) {
            $this->assertMatchesRegularExpression('/case '.$status.':/', $js, "Status $status is not handled");
        }
    }

    public function test_overridden_error_labels_reach_the_boot_payload(): void
    {
        config(['improveme.widget.labels.error_session' => 'Сесія завершилась — оновіть сторінку']);
        Route::middleware('web')->get('/_im/labels', fn () => response(
            '<html><body></body></html>', 200, ['Content-Type' => 'text/html'],
        ));

        $content = $this->get('/_im/labels')->getContent();

        $this->assertStringContainsString('"error_session"', $content);
        $this->assertStringContainsString(json_encode('Сесія завершилась — оновіть сторінку'), $content);
    }
}
