<?php

namespace App\Notifications\Contracts;

use App\Enums\EmailNotificationCategory;

/**
 * A notification whose email the user can switch off. The category is
 * logged with each email, so a spam complaint switches off that kind.
 */
interface HasEmailCategory
{
    public function emailCategory(): EmailNotificationCategory;
}
