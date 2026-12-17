<?php
declare(strict_types=1);


if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
if ($_ENV['APP_ENV']!=='development' || !in_array($_ENV['DB_HOST'],['localhost','127.0.0.1'],true)) throw new RuntimeException('Local only');
$db=AliveChMS\Core\System\Database::getInstance()->getConnection();
if (!$db->query("SELECT 1 FROM migration WHERE MigrationName='demo.seed.v1'")->fetchColumn()) throw new RuntimeException('Demo required');
// Independent SQL oracle for demo installations used for manual expense reviews.
echo json_encode($db->query("SELECT COUNT(*) AS records,
    SUM(ApprovalStatus IN ('Pending','Pending Approval')) AS pending,
    MAX(IF(ExpID=2,ApprovalStatus,NULL)) AS detail,
    SUM(IF(ApprovalStatus='Approved',ExpAmount,0)) AS approved
    FROM expense WHERE FiscalYearID=1 AND Deleted=0")->fetch(PDO::FETCH_ASSOC),JSON_THROW_ON_ERROR);
