<?php

namespace App\Webhooks;

enum NoticeStatus: string
{
    case Delivered = 'delivered';
    case Failed = 'failed';
    case Ignored = 'ignored';
    case Resolved = 'resolved';
}
