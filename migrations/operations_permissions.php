<?php
declare(strict_types=1);

use AliveChMS\Core\Identity\PermissionCatalog;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require_once $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
$db = new PDO('mysql:host='.$_ENV['DB_HOST'].';dbname='.$_ENV['DB_NAME'].';charset=utf8mb4',
    $_ENV['DB_USER'],$_ENV['DB_PASS'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
require __DIR__.'/operational_storage.php';
$db->beginTransaction();
try {
    $db->exec("INSERT INTO communication_status(StatusName) SELECT 'Simulated' WHERE NOT EXISTS
        (SELECT 1 FROM communication_status WHERE StatusName='Simulated')");
    $db->exec("INSERT INTO permission_category(CategoryName) SELECT 'Communications' WHERE NOT EXISTS
        (SELECT 1 FROM permission_category WHERE CategoryName='Communications')");
    $groups=$db->query('SELECT CategoryName,CategoryID FROM permission_category')->fetchAll(PDO::FETCH_KEY_PAIR);
    $update=$db->prepare('UPDATE permission SET CategoryID=?,PermissionDescription=? WHERE PermissionName=?');
    $insert = $db->prepare('INSERT INTO permission (PermissionName,PermissionDescription,CategoryID)
        SELECT ?,?,? WHERE NOT EXISTS (SELECT 1 FROM permission WHERE PermissionName=?)');
    $grant = $db->prepare("INSERT INTO role_permission (RoleID,PermissionID)
        SELECT DISTINCT r.RoleID,? FROM church_role r JOIN role_permission rp USING(RoleID)
        JOIN permission p USING(PermissionID) WHERE r.IsActive=1 AND r.IsSystemRole=1
        AND p.IsActive=1 AND p.PermissionName='reports.super_admin'");
    foreach (PermissionCatalog::OPERATIONS as $key=>$description) {
        $group=$groups[PermissionCatalog::group($key)] ?? throw new RuntimeException('Apply earlier permission migrations first.');
        $update->execute([$group,$description,$key]);
        $insert->execute([$key,$description,$group,$key]);
        if ($insert->rowCount()) $grant->execute([$db->lastInsertId()]);
    }
    $db->commit();
    echo "Operations permissions synchronized.\n";
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}
