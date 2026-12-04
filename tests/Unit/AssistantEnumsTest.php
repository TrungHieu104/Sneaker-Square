<?php

namespace Tests\Unit;

use App\Enums\AssistantIntent;
use App\Enums\AssistantTopic;
use PHPUnit\Framework\TestCase;

class AssistantEnumsTest extends TestCase
{
    public function test_assistant_intent_co_label_va_badge(): void
    {
        foreach (AssistantIntent::cases() as $intent) {
            $this->assertNotEmpty($intent->label());
            $this->assertNotEmpty($intent->badge());
        }
    }

    public function test_assistant_topic_co_badge(): void
    {
        foreach (AssistantTopic::cases() as $topic) {
            $this->assertNotEmpty($topic->value);
            $this->assertNotEmpty($topic->badge());
        }
    }
}
