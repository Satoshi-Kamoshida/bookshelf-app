<?php

namespace Tests\Unit;

use App\Enums\ReadingPlanStatus;
use PHPUnit\Framework\TestCase;

class ReadingPlanStatusTest extends TestCase
{
    // ステータスに対応する日本語表示名を取得できること
    public function test_status_returns_correct_label(): void
    {
        $this->assertSame(
            '読書中',
            ReadingPlanStatus::InProgress->label()
        );

        $this->assertSame(
            '読了',
            ReadingPlanStatus::Completed->label()
        );

        $this->assertSame(
            '期限切れ',
            ReadingPlanStatus::Expired->label()
        );
    }

    // badgeClassが空文字を返すこと
    public function test_status_returns_empty_badge_class(): void
    {
        $this->assertSame(
            '',
            ReadingPlanStatus::InProgress->badgeClass()
        );

        $this->assertSame(
            '',
            ReadingPlanStatus::Completed->badgeClass()
        );

        $this->assertSame(
            '',
            ReadingPlanStatus::Expired->badgeClass()
        );
    }
}
