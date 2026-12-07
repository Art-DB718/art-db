<?php

namespace App\Support;

use App\Models\Inquiry;
use App\Models\Scopes\OwnerScope;
use App\Models\SupportAccessLog;
use Illuminate\Database\Eloquent\Model;

/**
 * Writes one line to the owner's log whenever an admin reads that
 * owner's records through a support-access grant. Repeated reads of
 * the same kind of record are folded into one line per 10 minutes.
 */
class SupportAccessLogger
{
    public const WINDOW_SECONDS = 600;

    /** @var array<string,int> "admin|owner|type" => unix time last logged */
    protected static array $recent = [];

    public static function flush(): void
    {
        static::$recent = [];
    }

    public static function seen(Model $model): void
    {
        $admin = auth()->user();
        if (! $admin || ! $admin->isAdmin()) {
            return;
        }

        // Only private workspaces count: the admin panel and print routes.
        if (! OwnerScope::isActive() && ! request()->is('prints/*')) {
            return;
        }

        $ownerId = $model instanceof Inquiry ? $model->recipient_user_id : $model->owner_user_id;
        if (! OwnerAccess::isSupportView($admin, $ownerId)) {
            return;
        }

        static::record((int) $admin->id, (int) $ownerId, $model->getTable(), $model->getKey());
    }

    public static function record(int $adminId, int $ownerId, string $subject, mixed $subjectId = null): void
    {
        $key = $adminId.'|'.$ownerId.'|'.$subject;
        $now = now()->getTimestamp();

        if (($now - (static::$recent[$key] ?? 0)) < self::WINDOW_SECONDS) {
            return;
        }
        static::$recent[$key] = $now;

        $alreadyLogged = SupportAccessLog::query()
            ->where('admin_user_id', $adminId)->where('owner_user_id', $ownerId)
            ->where('subject', $subject)
            ->where('created_at', '>', now()->subSeconds(self::WINDOW_SECONDS))
            ->exists();

        if (! $alreadyLogged) {
            SupportAccessLog::create([
                'admin_user_id' => $adminId,
                'owner_user_id' => $ownerId,
                'subject'       => $subject,
                'subject_id'    => is_numeric($subjectId) ? (int) $subjectId : null,
                'path'          => mb_substr((string) request()->path(), 0, 255),
            ]);
        }
    }
}
