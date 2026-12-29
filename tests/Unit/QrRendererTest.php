<?php

namespace Tests\Unit;

use App\Payments\Qr\QrRenderer;
use Tests\TestCase;

class QrRendererTest extends TestCase
{
    /**
     * chillerlan/php-qrcode 5.0.0 threw "code length overflow" when a payload
     * filled a QR version exactly, so payments at these lengths could not
     * show a QR. Every length a payment payload can have must render.
     */
    public function test_payloads_of_every_length_render(): void
    {
        $renderer = new QrRenderer;
        $base = str_repeat('000201010212abcdef-+ Shop Lahore 5f46baf4eb104b6a', 8);

        foreach ([214, 252, 288, 332] as $length) {
            $svg = $renderer->svg(substr($base, 0, $length));

            $this->assertStringContainsString('<svg', $svg, "length {$length}");
        }

        for ($length = 120; $length <= 380; $length++) {
            $this->assertNotSame('', $renderer->png(substr($base, 0, $length), 2), "length {$length}");
        }
    }
}
