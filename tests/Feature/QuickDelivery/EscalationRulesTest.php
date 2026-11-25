<?php

namespace Tests\Feature\QuickDelivery;

use App\Http\Requests\Admin\EscalationStep\SaveRequest;
use App\Models\EscalationStep;
use App\Models\OrderEscalation;
use App\Models\QuickOrderMeta;
use App\Services\New\QuickDelivery\Escalation\Channels\PhoneNumberFormatter;
use App\Services\New\QuickDelivery\Escalation\EscalationProcessorService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Validator;
use ReflectionClass;
use Tests\TestCase;

class EscalationRulesTest extends TestCase
{
    private function processor(): EscalationProcessorService
    {
        return (new ReflectionClass(EscalationProcessorService::class))->newInstanceWithoutConstructor();
    }

    private function order(int $ageSeconds): QuickOrderMeta
    {
        $order = new QuickOrderMeta(['order_id' => 10]);
        $order->created_at = now()->subSeconds($ageSeconds);

        return $order;
    }

    private function step(array $attributes = []): EscalationStep
    {
        $step = new EscalationStep($attributes + ['delay_seconds' => 60, 'max_attempts' => 2, 'retry_interval_seconds' => 30]);
        $step->id = 1;

        return $step;
    }

    private function attempt(int $attempt, string $status, int $updatedSecondsAgo): OrderEscalation
    {
        $escalation = new OrderEscalation(['step_id' => 1, 'attempt' => $attempt, 'status' => $status]);
        $escalation->updated_at = Carbon::now()->subSeconds($updatedSecondsAgo);

        return $escalation;
    }

    public function test_a_step_is_not_due_before_its_delay(): void
    {
        $this->assertNull($this->processor()->nextAttempt($this->order(30), $this->step(), collect()));
    }

    public function test_a_due_step_with_no_history_starts_at_attempt_one(): void
    {
        $this->assertSame(1, $this->processor()->nextAttempt($this->order(61), $this->step(), collect()));
    }

    public function test_a_sent_step_is_never_repeated(): void
    {
        $history = collect([$this->attempt(1, 'sent', 100)]);

        $this->assertNull($this->processor()->nextAttempt($this->order(300), $this->step(), $history));
    }

    public function test_a_failed_step_retries_only_after_the_retry_interval(): void
    {
        $step = $this->step();

        $this->assertNull($this->processor()->nextAttempt($this->order(300), $step, collect([$this->attempt(1, 'failed', 10)])));
        $this->assertSame(2, $this->processor()->nextAttempt($this->order(300), $step, collect([$this->attempt(1, 'failed', 40)])));
    }

    public function test_retries_stop_at_the_maximum_attempts(): void
    {
        $history = collect([$this->attempt(1, 'failed', 500), $this->attempt(2, 'failed', 400)]);

        $this->assertNull($this->processor()->nextAttempt($this->order(900), $this->step(), $history));
    }

    public function test_an_attempt_still_being_sent_blocks_a_duplicate(): void
    {
        $history = collect([$this->attempt(1, 'sending', 5)]);

        $this->assertNull($this->processor()->nextAttempt($this->order(300), $this->step(), $history));
    }

    public function test_phone_numbers_are_normalised_to_international_format(): void
    {
        $formatter = new PhoneNumberFormatter();
        config(['quick_delivery.default_calling_code' => '880']);

        $this->assertSame('+8801712345678', $formatter->toInternational('+880 1712-345678'));
        $this->assertSame('+8801712345678', $formatter->toInternational('01712345678'));
        $this->assertNull($formatter->toInternational('12'));
        $this->assertNull($formatter->toInternational(null));
    }

    public function test_local_numbers_are_rejected_when_no_calling_code_is_configured(): void
    {
        config(['quick_delivery.default_calling_code' => '']);

        $this->assertNull((new PhoneNumberFormatter())->toInternational('01712345678'));
    }

    public function test_step_rules_enforce_limits_and_known_channels(): void
    {
        $rules = (new SaveRequest())->rules();
        $valid = ['channel' => 'voice', 'delay_seconds' => 90, 'max_attempts' => 2, 'retry_interval_seconds' => 30];

        $this->assertTrue(Validator::make($valid, $rules)->passes());
        $this->assertFalse(Validator::make([...$valid, 'channel' => 'sms'], $rules)->passes());
        $this->assertFalse(Validator::make([...$valid, 'delay_seconds' => 5], $rules)->passes());
        $this->assertFalse(Validator::make([...$valid, 'max_attempts' => 0], $rules)->passes());
    }
}
