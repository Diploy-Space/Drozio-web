<?php

namespace Tests\Unit;

use App\Services\RecaptchaService;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;
use Tests\TestCase;

class ImageCaptchaVerificationTest extends TestCase
{
    #[DataProvider('attempts')]
    public function test_the_image_captcha_is_matched(?string $expected, mixed $submitted, bool $allowMissingValue, bool $passes): void
    {
        $method = new ReflectionMethod(RecaptchaService::class, 'matchesImageCaptcha');

        $this->assertSame($passes, $method->invoke(null, $expected, $submitted, $allowMissingValue));
    }

    public static function attempts(): array
    {
        return [
            'nothing loaded and nothing sent is rejected' => [null, null, false, false],
            'empty value is rejected' => [null, '', false, false],
            'loaded captcha and nothing sent is rejected' => ['aB3d', null, false, false],
            'wrong value is rejected' => ['aB3d', 'zzzz', false, false],
            'value without a loaded captcha is rejected' => [null, 'aB3d', false, false],
            'array value is rejected' => ['aB3d', ['aB3d'], false, false],
            'matching value passes ignoring case' => ['aB3d', 'Ab3D', false, true],
            'resend without a captcha passes when allowed' => [null, null, true, true],
            'resend still fails against a loaded captcha' => ['aB3d', null, true, false],
        ];
    }
}
