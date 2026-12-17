<?php
declare(strict_types=1);

use AliveChMS\Core\Identity\PermissionCatalog;

if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
$root = dirname(__DIR__);
require_once $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
$db = new PDO('mysql:host='.$_ENV['DB_HOST'].';dbname='.$_ENV['DB_NAME'].';charset=utf8mb4',
    $_ENV['DB_USER'],$_ENV['DB_PASS'],[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->beginTransaction();
try {
    $group = $db->query("SELECT CategoryID FROM permission_category WHERE CategoryName='Dashboard & Reports'")->fetchColumn();
    if (!$group) throw new RuntimeException('Apply the settings permissions migration first.');
    $insert = $db->prepare('INSERT INTO permission (PermissionName,PermissionDescription,CategoryID)
        SELECT ?,?,? WHERE NOT EXISTS (SELECT 1 FROM permission WHERE PermissionName=?)');
    $grant = $db->prepare("INSERT INTO role_permission (RoleID,PermissionID)
        SELECT DISTINCT r.RoleID,? FROM church_role r JOIN role_permission rp USING(RoleID)
        JOIN permission p USING(PermissionID) WHERE r.IsActive=1 AND r.IsSystemRole=1
        AND p.IsActive=1 AND p.PermissionName='reports.super_admin'");
    foreach (PermissionCatalog::ANALYTICS as $key=>$description) {
        $insert->execute([$key,$description,$group,$key]);
        if ($insert->rowCount()) $grant->execute([$db->lastInsertId()]);
    }
    $db->commit();
    echo "Analytics permissions synchronized.\n";
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}
