<?php
declare(strict_types=1);

use AliveChMS\Core\Identity\Auth;
use AliveChMS\Core\Identity\RBAC;
use AliveChMS\Core\Operations\Operations;
use AliveChMS\Core\System\BaseRoute;
use AliveChMS\Core\System\Database;
use AliveChMS\Core\System\ResponseHelper;

final class OperationsRoutes extends BaseRoute
{
    public static function handle(): void
    {
        global $method,$pathParts;
        self::authenticate();
        self::disableCache();
        $member=Auth::getCurrentMemberId();
        self::rateLimit('operations:'.$member,150,60);
        $module=$pathParts[1] ?? '';
        $action=$pathParts[2] ?? '';
        $id=$pathParts[3] ?? '0';
        if (!isset(Operations::MODULES[$module]) || !ctype_digit($id) || count($pathParts)>4) ResponseHelper::notFound();
        $id=(int)$id;
        [,,$view,$commands]=Operations::MODULES[$module];
        self::authorize($view);
        $admin=$module==='documents' && RBAC::hasPermission($member,'documents.override');
        $service=new Operations(Database::getInstance()->getConnection(),Auth::getCurrentUserId(),$member);
        try {
            if ($method==='GET' && $action==='') {
                $event=(int)($_GET['event'] ?? 0);
                $actions=[];
                foreach ($commands as $key=>$permission) {
                    if ($key==='send' && ($_ENV['OPERATIONS_LIVE_DELIVERY'] ?? '')!=='true') continue;
                    if (RBAC::hasPermission($member,$permission)) $actions[]=$key;
                }
                $catalog=$service->catalog($module,(bool)$actions);
                if ($module==='attendance') {
                    $catalog['options']['events']=$service->rowsForAttendance();
                }
                if ($module==='messages' && RBAC::hasPermission($member,'templates.view'))
                    $catalog['templates']=$service->listing('templates');
                $rows=$service->listing($module,$event,$admin);
                if ($module==='documents') {
                    foreach ($rows as &$row) {
                        $row['CanManage']=(int)($admin || $row['UploadedBy']==$member);
                        unset($row['FileURL']);
                    }
                    unset($row);
                }
                ResponseHelper::success($catalog+compact('actions','rows'));
            }
            if ($method==='GET' && $module==='visitors' && $action==='timeline')
                ResponseHelper::success($service->timeline($id));
            if (!isset($commands[$action])) ResponseHelper::notFound();
            self::authorize($commands[$action]);
            if ($method==='GET' && $module==='documents' && $action==='download') {
                $file=$service->download($id,$admin);
                header('Content-Type: application/octet-stream');
                header("Content-Disposition: attachment; filename*=UTF-8''".rawurlencode($file['OriginalName']));
                header('X-Content-Type-Options: nosniff');
                echo $file['Content'];
                exit;
            }
            if ($method!=='POST' || $action==='download') ResponseHelper::notFound();
            $upload=[];
            if ($module==='documents' && $action==='create') {
                $file=$_FILES['file'] ?? [];
                if (($file['error'] ?? 1)!==UPLOAD_ERR_OK || $file['size']>5*1024*1024 || !is_uploaded_file($file['tmp_name']))
                    throw new DomainException('Select a file up to 5 MB.');
                $upload=['name'=>$file['name'],'content'=>file_get_contents($file['tmp_name'])];
                $data=$_POST;
            } else {
                $data=self::getPayload();
            }
            if ($module==='assignments') {
                if (($data['Status'] ?? '')==='Completed') self::authorize('events.complete');
                if (($data['Status'] ?? '')==='Cancelled') self::authorize('events.remove');
            }
            if ($module==='assets' && isset($data['AssetStatusID'])) {
                $status=Database::getInstance()->getConnection()->prepare('SELECT StatusName FROM asset_status WHERE StatusID=?');
                $status->execute([$data['AssetStatusID']]);
                if ($status->fetchColumn()==='Retired') self::authorize('assets.retire');
            }
            if ($action==='convert') self::authorize(empty($data['ConvertedToMemberID'])?'members.create':'members.view');
            $saved=$service->atomic(fn()=>$service->change($module,$action,$id,$data,$admin,$upload));
            ResponseHelper::success(['id'=>$saved]);
        } catch (DomainException $e) {
            ResponseHelper::error($e->getMessage(),422);
        }
    }
}
OperationsRoutes::handle();
