<?php
declare(strict_types=1);

use AliveChMS\Core\Identity\Auth;
use AliveChMS\Core\System\BaseRoute;
use AliveChMS\Core\System\Database;
use AliveChMS\Core\System\ResponseHelper;
use AliveChMS\Core\System\SettingsManagement;

final class ConfigurationRoutes extends BaseRoute
{
    public static function handle(): void
    {
        global $method,$pathParts;
        self::authenticate();
        self::disableCache();
        self::rateLimit('configuration:'.Auth::getCurrentUserId(),120,60);
        $manager = new SettingsManagement(Database::getInstance()->getConnection(),Auth::getCurrentUserId(),Auth::getCurrentMemberId());
        $parts = $pathParts;
        $legacy = $parts[0]!=='configuration';
        if (!$legacy) array_shift($parts);
        $module = match ($parts[0] ?? '') {
            'branch','branches'=>'branches',
            'fiscalyear','fiscal_years'=>'fiscal_years',
            'reference_data'=>'reference_data',
            default=>ResponseHelper::notFound()
        };
        $list = $module==='reference_data' ? ($parts[1] ?? '') : '';
        if ($list!=='') array_splice($parts,1,1);
        $action = $parts[1] ?? 'view';
        $id = $parts[2] ?? '';
        if (ctype_digit((string)$action)) [$id,$action]=[$action,$id];
        if ($method==='GET' && $action==='view') {
            self::authorize($module.'.view');
            try {
                ResponseHelper::success(match ($module) {
                    'branches'=>['rows'=>$manager->branches(),'zones'=>DateTimeZone::listIdentifiers()],
                    'fiscal_years'=>['rows'=>$manager->years(),'branches'=>array_map(
                        fn($b)=>array_intersect_key($b,array_flip(['BranchID','BranchName','IsActive'])),$manager->branches())],
                    'reference_data'=>['catalog'=>SettingsManagement::catalog(),'rows'=>$manager->values($list)],
                });
            } catch (DomainException $e) { ResponseHelper::error($e->getMessage(),422); }
        }
        $action = match ($method.' '.$action) {
            'POST create'=>'create','PUT update'=>'edit','POST activate'=>'activate','POST close'=>'close',
            'DELETE delete','POST delete'=>'delete','POST archive','POST restore'=>'archive',
            default=>ResponseHelper::notFound()
        };
        if (!isset(\AliveChMS\Core\Identity\PermissionCatalog::SETTINGS[$module.'.'.$action])) ResponseHelper::notFound();
        self::authorize($module.'.'.$action);
        if ($action!=='create' && (!ctype_digit((string)$id) || (int)$id<1)) ResponseHelper::error('Invalid record ID.');
        $id = $action==='create'?0:(int)$id;
        $data = in_array($action,['create','edit'],true) ? self::getPayload() : [];
        $status = $legacy && !$id ? ($data['status'] ?? (($data['is_active'] ?? true)?'Active':'Draft')) : 'Draft';
        if ($module==='fiscal_years' && $status==='Active') self::authorize('fiscal_years.activate');
        try {
            $saved = $manager->atomic(fn()=>match ($module) {
                'branches'=>$action==='archive' ? $manager->setBranchActive($id,$parts[1]==='restore') : $manager->saveBranch($id,$data),
                'fiscal_years'=>in_array($action,['create','edit'],true) ? $manager->saveYear($id,$data,$status) : $manager->transition($id,$action),
                'reference_data'=>$action==='delete' ? $manager->deleteValue($list,$id) : $manager->saveValue($list,$id,$data),
            });
            $result = ['id'=>$saved ?? $id,'status'=>'success'];
            if ($module==='fiscal_years') $result['fiscal_year_id'] = $result['id'];
            if ($module==='branches') $result['branch_id'] = $result['id'];
            ResponseHelper::success($result,'Saved',$action==='create'?201:200);
        } catch (DomainException $e) {
            ResponseHelper::error($e->getMessage(),422);
        } catch (PDOException $e) {
            if ($e->getCode()==='23000') ResponseHelper::error('Duplicate value or linked record.',409);
            throw $e;
        }
    }
}
ConfigurationRoutes::handle();
