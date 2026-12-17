<?php
declare(strict_types=1);

use AliveChMS\Core\Identity\RoleAdministration;
use AliveChMS\Core\Identity\BranchAccess;
use AliveChMS\Core\Financial\Finance;
use AliveChMS\Core\Financial\FinanceOptions;
use AliveChMS\Core\System\Database;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
if ($_ENV['APP_ENV'] !== 'development' || !in_array($_ENV['DB_HOST'],['localhost','127.0.0.1'],true)) {
    throw new RuntimeException('Local demo only.');
}
$db = Database::getInstance()->getConnection();
if (!$db->query("SELECT 1 FROM migration WHERE MigrationName='demo.seed.v1'")->fetchColumn()) throw new RuntimeException('Demo required.');

function verifyScope(bool $ok,string $label):void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
function denyScope(callable $test,string $label):void {
    try { $test(); } catch (DomainException $e) { verifyScope(true,$label);return; }
    throw new RuntimeException($label);
}
$db->beginTransaction();
try {
    $roles=new RoleAdministration($db,1,1);
    $catalog=array_column($roles->permissions(),'id','name');
    $legacyKeys=preg_grep('/^(?![a-z_]+\.[a-z]+$)|\.manage$/',array_keys($catalog));
    verifyScope(!$legacyKeys,'single word actions'.($legacyKeys ? ': '.implode(', ',$legacyKeys) : ''));
    $super=BranchAccess::resolve($db,1);
    verifyScope($super['branch']===null && !array_diff_key($catalog,array_flip($super['permissions'])),'super admin unrestricted');
    $member=(int)$db->query('SELECT MbrID FROM churchmember WHERE BranchID=1 AND MbrID<>1 AND Deleted=0 ORDER BY MbrID LIMIT 1')->fetchColumn();
    $name='Scope '.bin2hex(random_bytes(6));
    $role=$roles->save(0,['name'=>$name,'permission_ids'=>[$catalog['members.view'],$catalog['members.create']]])['role_id'];
    $second=$roles->save(0,['name'=>$name.' home','permission_ids'=>[$catalog['pledges.pay']]])['role_id'];
    $db->exec("INSERT INTO member_role(MbrID,RoleID,StartDate) VALUES ($member,$role,CURDATE()),($member,$second,CURDATE())");
    $home=BranchAccess::resolve($db,$member);
    verifyScope($home['branch']===1 && in_array('pledges.pay',$home['permissions']),'home branch by default');
    denyScope(fn()=>BranchAccess::resolve($db,$member,2),'reject unspecified branch');
    denyScope(fn()=>$roles->save($role,['branch_ids'=>[2147483647]]),'reject unknown branch');
    denyScope(fn()=>$roles->save($role,['permission_ids'=>[$catalog['reports.dashboard']]]),'protect global dashboard');
    $roles->save($role,['branch_ids'=>[2]]);
    $scope=BranchAccess::resolve($db,$member,2);
    verifyScope(count($scope['permissions'])===2 && in_array('members.create',$scope['permissions']) &&
        in_array('members.view',$scope['permissions']) && !in_array('members.delete',$scope['permissions']),'no grant leakage between roles');
    $roles->save($role,['permission_ids'=>[$catalog['members.create']]]);
    verifyScope(BranchAccess::resolve($db,$member,2)['permissions']===['members.create'],'immediate permission revocation');
    $roles->save($role,['permission_ids'=>[$catalog['members.view'],$catalog['members.create']]]);
    $roles->save($role,['branch_ids'=>[]]);
    denyScope(fn()=>BranchAccess::resolve($db,$member,2),'immediate branch revocation');
    $_SERVER['HTTP_X_BRANCH_ID']='2';
    verifyScope(BranchAccess::session($member)['active_branch']===1,'refresh returns to home after branch revocation');
    $_SERVER['HTTP_X_BRANCH_ID']='2junk';
    denyScope(fn()=>BranchAccess::requestedBranch(),'reject malformed branch header');
    unset($_SERVER['HTTP_X_BRANCH_ID']);
    $roles->save($role,['branch_ids'=>[2]]);
    $db->exec("UPDATE member_role SET IsActive=0 WHERE RoleID=$role");
    denyScope(fn()=>BranchAccess::resolve($db,$member,2),'disabled assignment ignored');
    $db->exec("UPDATE member_role SET IsActive=1 WHERE RoleID=$role");
    $db->exec("UPDATE member_role SET EndDate=CURDATE()-INTERVAL 1 DAY WHERE RoleID=$role");
    denyScope(fn()=>BranchAccess::resolve($db,$member,2),'expired assignment ignored');
    $db->exec("UPDATE member_role SET EndDate=NULL WHERE RoleID=$role");
    $counts=[];
    foreach (['churchmember','church_group','church_event','branch','visitor','contribution','expense','family','asset','fiscal_year'] as $table)
        $counts[$table]=(int)$db->query("SELECT COUNT(*) FROM $table WHERE BranchID=2")->fetchColumn();
    $phones=$db->query('SELECT COUNT(*) FROM member_phone JOIN churchmember USING(MbrID) WHERE BranchID=2')->fetchColumn();
    $year=(int)$db->query("SELECT FiscalYearID FROM fiscal_year WHERE BranchID=2 AND Status='Active'")->fetchColumn();
    $giving=(float)$db->query("SELECT SUM(ContributionAmount) FROM contribution WHERE FiscalYearID=$year AND Deleted=0")->fetchColumn();
    $_GET['branch_id']='1';
    denyScope(fn()=>BranchAccess::activate($db,$member,2),'deny mismatching query branch');
    unset($_GET['branch_id']);
    BranchAccess::activate($db,$member,2);
    foreach ($counts as $table=>$count)
        verifyScope((int)$db->query("SELECT COUNT(*) FROM $table")->fetchColumn()===$count && !$db->query("SELECT COUNT(*) FROM $table WHERE BranchID<>2")->fetchColumn(),"scope $table");
    verifyScope($db->query('SELECT COUNT(*) FROM member_phone')->fetchColumn()==$phones,'scope dependent phone records');
    verifyScope(array_unique(array_column(FinanceOptions::get('finance')['years'],'BranchID'))===[2],'scope fiscal-year options');
    verifyScope((float)Finance::getContributionSummary($year)['totals']['contributions']===$giving,'scope contribution report and join shared types');
    verifyScope(!$db->exec("UPDATE churchmember SET MbrFirstName='Scope Test' WHERE MbrID=$member"),'cross-branch update blocked');
    verifyScope($db->exec("UPDATE churchmember SET MbrFirstName='Scope Test' WHERE BranchID=2 LIMIT 1")===1,'local update allowed');
    try {
        $db->exec("UPDATE churchmember SET BranchID=1 WHERE BranchID=2 LIMIT 1");
        throw new RuntimeException('Branch transfer should fail');
    } catch (PDOException $e) {
        verifyScope($e->errorInfo[1]===1369,'view check blocks branch transfer');
    }
} finally { $db->rollBack(); }
