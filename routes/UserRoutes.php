<?php
declare(strict_types=1);

use AliveChMS\Core\Identity\Auth;
use AliveChMS\Core\Identity\UserAdministration;
use AliveChMS\Core\System\BaseRoute;
use AliveChMS\Core\System\Database;
use AliveChMS\Core\System\ResponseHelper;

final class UserRoutes extends BaseRoute
{
    public static function handle(): void
    {
        global $method, $path, $pathParts;
        self::authenticate();
        self::authorize('users.view');
        self::disableCache();
        self::rateLimit(maxAttempts: 100, windowSeconds: 60);
        $users = new UserAdministration(Database::getInstance()->getConnection(),Auth::getCurrentUserId(),Auth::getCurrentMemberId());
        [$page,$limit] = self::getPagination(25,100);
        $action = $pathParts[1] ?? '';
        if ($method === 'GET') {
            $filters = self::getFilters(['query','search','is_active','role_id','sort_by','sort_dir']);
            $data = match ($action) {
                'all' => $users->directory($filters,$page,$limit),
                'eligible-members' => $users->directory($filters,1,25,true)['data'],
                'stats' => $users->stats(),
                'roles' => ['roles'=>$users->roles(self::getIdFromPath($pathParts,2))],
                'activity-log' => ['data'=>$users->activity(self::getIdFromPath($pathParts,2),$page,$limit)],
                default => ResponseHelper::notFound()
            };
            ResponseHelper::success($data);
        }
        if ($method !== 'POST') ResponseHelper::notFound();
        $input = self::getPayload([],false);
        if ($action === 'assign-roles' || !empty($input['role_ids'])) self::authorize('roles.assign');
        self::authorize(match ($action) {
            'grant-access'=>'users.create', 'assign-roles'=>'roles.assign',
            'toggle-active','bulk-toggle-active'=>($input['is_active'] ?? false) ? 'users.activate':'users.deactivate',
            'reset-password'=>'users.reset', 'revoke-access','bulk-revoke-access'=>'users.revoke',
            default=>ResponseHelper::notFound()
        });
        $members = match ($action) {
            'bulk-toggle-active','bulk-revoke-access' => $input['mbr_ids'] ?? [],
            'grant-access' => [$input['mbr_id'] ?? null],
            'assign-roles','toggle-active','reset-password','revoke-access' => [self::getIdFromPath($pathParts,2)],
            default => ResponseHelper::notFound()
        };
        if (!is_array($members)) ResponseHelper::error('Invalid members.');
        $action = preg_replace('/^bulk-/', '', $action);
        try {
            $result = $users->atomic(fn() => $users->change($action,$members,$input));
            ResponseHelper::success($result);
        } catch (DomainException $e) {
            ResponseHelper::error($e->getMessage(),422);
        } catch (PDOException $e) {
            if ($e->getCode() === '23000') ResponseHelper::error('Username, member or email already registered.',409);
            throw $e;
        }
    }
}
UserRoutes::handle();
