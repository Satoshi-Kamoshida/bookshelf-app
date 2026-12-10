<?php

namespace App\Enums;

enum ReadingPlanStatus: string
{
    case InProgress = 'in_progress';
    case Completed = 'completed';
    case Expired = 'expired';

    // ステータスの日本語表示名を取得する。
    public function label(): string
    {
        return match ($this) {
            self::InProgress => '読書中',
            self::Completed => '読了',
            self::Expired => '期限切れ',
        };
    }

    // ステータスに対応するCSSクラスを取得する。
    public function badgeClass(): string
    {
        return '';
    }
}
