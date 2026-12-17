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
    $insert = $db->prepare('INSERT INTO permission (PermissionName,PermissionDescription)
        SELECT ?,? WHERE NOT EXISTS (SELECT 1 FROM permission WHERE PermissionName=?)');
    $grant = $db->prepare("INSERT INTO role_permission(RoleID,PermissionID)
        SELECT r.RoleID,p.PermissionID FROM church_role r CROSS JOIN permission p
        WHERE p.PermissionName=? AND r.IsActive=1 AND p.IsActive=1 AND
        ((r.IsSystemRole=1 AND EXISTS (SELECT 1 FROM role_permission rp JOIN permission q USING(PermissionID)
          WHERE rp.RoleID=r.RoleID AND q.PermissionName='reports.super_admin' AND q.IsActive=1))
          OR EXISTS (SELECT 1 FROM role_permission rp JOIN permission q USING(PermissionID)
          WHERE rp.RoleID=r.RoleID AND q.PermissionName=? AND q.IsActive=1))
        AND NOT EXISTS (SELECT 1 FROM role_permission rp WHERE rp.RoleID=r.RoleID AND rp.PermissionID=p.PermissionID)");
    foreach (PermissionCatalog::SETTINGS as $key=>$description) {
        $insert->execute([$key,$description,$key]);
        if (!$insert->rowCount()) continue;
        // Preserve pre-existing fiscal and lookup editors. New branch writes are opt-in.
        $legacy = match ($key) {
            'fiscal_years.view'=>'finances.view',
            'fiscal_years.create','fiscal_years.activate','fiscal_years.close','fiscal_years.delete',
            'reference_data.view','reference_data.create','reference_data.edit','reference_data.delete'=>'settings.edit',
            default=>null,
        };
        $grant->execute([$key,$legacy]);
    }
    $categories = $db->query('SELECT CategoryName,CategoryID FROM permission_category')->fetchAll(PDO::FETCH_KEY_PAIR);
    $add = $db->prepare('INSERT INTO permission_category(CategoryName) VALUES (?)');
    $update = $db->prepare("UPDATE permission SET CategoryID=?,PermissionDescription=COALESCE(NULLIF(PermissionDescription,''),?) WHERE PermissionName=?");
    foreach ($db->query('SELECT PermissionName FROM permission')->fetchAll(PDO::FETCH_COLUMN) as $key) {
        $name = PermissionCatalog::group($key);
        if ($name === null) continue;
        if (!isset($categories[$name])) {
            $add->execute([$name]);
            $categories[$name] = $db->lastInsertId();
        }
        $update->execute([$categories[$name],PermissionCatalog::description($key),$key]);
    }
    $db->commit();
    echo "Settings permissions synchronized.\n";
} catch (Throwable $e) {
    $db->rollBack();
    throw $e;
}
