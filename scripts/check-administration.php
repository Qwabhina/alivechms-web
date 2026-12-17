<?php
declare(strict_types=1);

use AliveChMS\Core\Identity\RoleAdministration;
use AliveChMS\Core\Identity\UserAdministration;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
if ($_ENV['APP_ENV'] !== 'development' || !in_array($_ENV['DB_HOST'],['localhost','127.0.0.1'],true)) {
    throw new RuntimeException('Local demo only.');
}
$db = new PDO('mysql:host='.$_ENV['DB_HOST'].';dbname='.$_ENV['DB_NAME'].';charset=utf8mb4',
    $_ENV['DB_USER'],$_ENV['DB_PASS'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
if (!$db->query("SELECT 1 FROM migration WHERE MigrationName='demo.seed.v1'")->fetchColumn()) throw new RuntimeException('Demo required.');
function checkAdmin(bool $ok, string $label): void {
    if (!$ok) throw new RuntimeException($label);
    echo "PASS $label\n";
}
function rejectAdmin(callable $test, string $label): void {
    try { $test(); } catch (DomainException $e) { checkAdmin(true,$label); return; }
    throw new RuntimeException($label);
}
$users = new UserAdministration($db,1,1);
$roles = new RoleAdministration($db,1,1);
$name = 'test'.bin2hex(random_bytes(6));
$mid = (int)$db->query("SELECT MbrID FROM churchmember m WHERE m.Deleted=0 AND m.MbrEmailAddress IS NOT NULL
    AND NOT EXISTS (SELECT 1 FROM member_role r WHERE r.MbrID=m.MbrID)
    AND NOT EXISTS (SELECT 1 FROM user_authentication u WHERE u.MbrID=m.MbrID) LIMIT 1")->fetchColumn();
checkAdmin($mid>1,'eligible fixture');
$before = $users->stats()['total_users'];
$db->beginTransaction();
try {
    $pid = (int)$db->query("SELECT PermissionID FROM permission WHERE PermissionName='members.view'")->fetchColumn();
    $rid = $roles->save(0,['name'=>$name,'permission_ids'=>[$pid]])['role_id'];
    $matrix = array_column($roles->matrix(),'permissions');
    checkAdmin(count(array_filter($matrix,fn($p)=>isset($p->{'members.view'})))>=2,'matrix grant');
    rejectAdmin(fn()=>$roles->save($rid,['expected_permission_ids'=>[],'permission_ids'=>[]]),'reject stale permission edits');
    $roles->save($rid,['name'=>$name.'edited','is_active'=>false,'permission_ids'=>[]]);
    checkAdmin(!$db->query("SELECT COUNT(*) FROM role_permission WHERE RoleID=$rid")->fetchColumn(),'permission removal');
    $roles->save($rid,['is_active'=>true,'permission_ids'=>[$pid]]);
    $users->change('grant-access',[$mid],['username'=>$name,'password'=>bin2hex(random_bytes(12)),'role_ids'=>[$rid]]);
    checkAdmin($users->roles($mid)[0]['RoleID']==$rid,'grant and assign');
    checkAdmin($users->directory(['search'=>$name,'role_id'=>$rid],1,10)['meta']['total']===1,'filtered listing');
    rejectAdmin(fn()=>$roles->save($rid,[],true),'protect assigned roles');
    rejectAdmin(fn()=>$roles->save(1,['permission_ids'=>[]]),'protect system role');
    rejectAdmin(fn()=>$users->change('toggle-active',[1],['is_active'=>false]),'protect own account');
    $limited = new RoleAdministration($db,1,$mid);
    $outside = (int)$db->query("SELECT PermissionID FROM permission WHERE PermissionName='audit.view'")->fetchColumn();
    rejectAdmin(fn()=>$limited->save($rid,['permission_ids'=>[$outside]]),'reject changes to own assigned role');
    $users->change('toggle-active',[$mid],['is_active'=>false]);
    checkAdmin($users->directory(['search'=>$name,'is_active'=>'false'],1,10)['meta']['total']===1,'deactivate');
    $users->change('toggle-active',[$mid],['is_active'=>true]);
    $password = bin2hex(random_bytes(12));
    $users->change('reset-password',[$mid],['password'=>$password]);
    checkAdmin(password_verify($password,$db->query("SELECT PasswordHash FROM user_authentication WHERE MbrID=$mid")->fetchColumn()),'password reset');
    $users->change('assign-roles',[$mid],['role_ids'=>[],'replace'=>true]);
    checkAdmin(!$users->roles($mid),'remove assignment');
    $users->change('revoke-access',[$mid],[]);
    checkAdmin($users->stats()['total_users']===$before,'revoke without deleting member');
    $unused = $roles->save(0,['name'=>$name.'unused'])['role_id'];
    rejectAdmin(fn()=>$limited->save($unused,['permission_ids'=>[$outside]]),'prevent delegation outside own permissions');
    $roles->save($unused,[],true);
    checkAdmin(!$db->query("SELECT COUNT(*) FROM church_role WHERE RoleID=$unused")->fetchColumn(),'delete unused role');
    checkAdmin((bool)$db->query("SELECT COUNT(*) FROM audit_log WHERE entity_type='Role' AND entity_id=$rid AND action='ROLE_UPDATED'")->fetchColumn(),'audit writes');
} finally {
    $db->rollBack();
}
checkAdmin(!$db->query("SELECT COUNT(*) FROM church_role WHERE RoleID=$rid")->fetchColumn()
    && !$db->query("SELECT COUNT(*) FROM audit_log WHERE entity_type='Role' AND entity_id=$rid")->fetchColumn()
    && $users->stats()['total_users']===$before,'rollback');
