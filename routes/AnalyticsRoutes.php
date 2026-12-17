<?php
declare(strict_types=1);

use AliveChMS\Core\Identity\Auth;
use AliveChMS\Core\Operations\Analytics;
use AliveChMS\Core\System\BaseRoute;
use AliveChMS\Core\System\Database;
use AliveChMS\Core\System\ResponseHelper;

final class AnalyticsRoutes extends BaseRoute
{
    public static function handle(): void
    {
        global $method,$path;
        self::authenticate();
        self::disableCache();
        self::rateLimit('reports:'.Auth::getCurrentUserId(),120,60);
        $kind=match ($method.' '.$path) {
            'GET reports/membership'=>'membership',
            'GET reports/attendance'=>'attendance',
            default=>ResponseHelper::notFound()
        };
        self::authorize('reports.'.$kind);
        try {
            $analytics=new Analytics(Database::getInstance()->getConnection());
            ResponseHelper::success($analytics->report($kind,$_GET));
        } catch (DomainException $e) {
            ResponseHelper::error($e->getMessage(),422);
        }
    }
}
AnalyticsRoutes::handle();
