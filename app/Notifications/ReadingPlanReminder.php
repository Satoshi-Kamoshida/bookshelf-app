<?php

namespace App\Notifications;

use App\Models\ReadingPlan;
use App\Models\User;
use Illuminate\Notifications\Notification;

class ReadingPlanReminder extends Notification
{
    // 読書計画リマインダーの通知情報を受け取る。
    public function __construct(
        private ReadingPlan $readingPlan,
        private string $timing
    ) {}

    // 通知の送信チャネルを指定する。
    public function via(User $notifiable): array
    {
        return ['database'];
    }

    // データベースに保存する通知内容を生成する。
    public function toDatabase(User $notifiable): array
    {
        $bookTitle = $this->readingPlan->book->title;

        $message = match ($this->timing) {
            'three_days_before' => [
                'title' => '読書計画の期日まであと3日です',
                'body' => "「{$bookTitle}」の読書計画の期日が近づいています。",
            ],
            'on_due_date' => [
                'title' => '本日は読書計画の期日です',
                'body' => "「{$bookTitle}」の読書計画は本日が期日です。",
            ],
            'three_days_after' => [
                'title' => '読書計画の期日を3日過ぎています',
                'body' => "「{$bookTitle}」の読書計画の期日を過ぎています。",
            ],
        };

        return [
            'reading_plan_id' => $this->readingPlan->id,
            'target_date' => $this->readingPlan->target_date->toDateString(),
            'timing' => $this->timing,
            'title' => $message['title'],
            'body' => $message['body'],
        ];
    }
}
