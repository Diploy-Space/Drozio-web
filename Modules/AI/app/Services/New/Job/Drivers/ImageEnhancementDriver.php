<?php

namespace Modules\AI\app\Services\New\Job\Drivers;

interface ImageEnhancementDriver
{
    public function enhance(string $imageContents, string $mime, string $mode, array $options): array;
}
