<?php

namespace App\Notifications;

use App\Models\Package;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

/**
 * Memberi tahu unit pemilik bahwa salah satu alatnya bermasalah — dinyatakan
 * hilang/rusak (Koreksi Admin) atau tidak lulus uji checklist QC. Tanpa ini,
 * unit tidak akan pernah tahu alatnya bermasalah kecuali bertanya manual ke CSSD.
 */
class PackageIssueReported extends Notification
{
    use Queueable;

    public function __construct(
        public readonly Package $package,
        public readonly string $title,
        public readonly string $message,
    ) {}

    /** @return array<int, string> */
    public function via(object $notifiable): array
    {
        return ['database'];
    }

    /** @return array<string, mixed> */
    public function toArray(object $notifiable): array
    {
        return [
            'type' => 'item_issue',
            'title' => $this->title,
            'message' => $this->message,
            'package_id' => $this->package->id,
            'public_code' => $this->package->public_code,
            'url' => route('packages.show', $this->package->id),
        ];
    }
}
