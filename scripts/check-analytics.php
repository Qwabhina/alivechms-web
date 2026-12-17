<?php
declare(strict_types=1);

use AliveChMS\Core\Operations\Analytics;
use AliveChMS\Core\Identity\PermissionCatalog;

if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
if ($_ENV['APP_ENV']!=='development' || !in_array($_ENV['DB_HOST'],['localhost','127.0.0.1'],true)) throw new RuntimeException('Local only');
$db=AliveChMS\Core\System\Database::getInstance()->getConnection();
if (!$db->query("SELECT 1 FROM migration WHERE MigrationName='demo.seed.v1'")->fetchColumn()) throw new RuntimeException('Demo required');
function verifyReport(bool $value,string $label): void {
    if (!$value) throw new RuntimeException($label);
    echo "PASS $label\n";
}
function rejectReport(callable $operation,string $label): void {
    try { $operation(); } catch (DomainException) { verifyReport(true,$label); return; }
    throw new RuntimeException($label);
}
$a=new Analytics($db);
$dates=$db->query('SELECT MIN(MbrRegistrationDate) first_day, MAX(MbrRegistrationDate) last_day FROM churchmember WHERE Deleted=0')->fetch();
$range=['from'=>$dates['first_day'],'to'=>date('Y-m-d')];
$members=fn(array $params=[])=>$a->report('membership',$params+$range);
$attendance=fn(array $params=[])=>$a->report('attendance',$params+$range);
$db->beginTransaction();
try {
    $grants=$db->query("SELECT PermissionName FROM permission JOIN permission_category USING(CategoryID)
        WHERE CategoryName='Dashboard & Reports' AND IsActive=1")->fetchAll(PDO::FETCH_COLUMN);
    verifyReport(!array_diff(array_keys(PermissionCatalog::ANALYTICS),$grants),'grouped report permissions');
    $m=$members();
    verifyReport($m['metrics']['Registered by end']===48 && $m['metrics']['Active now']===45,'directory totals');
    verifyReport($m['metrics']['New registrations']===48 && $m['metrics']['Registration growth']==='—','empty starting cohort');
    verifyReport(array_sum(array_column($m['tables']['Registration months'],'Registered'))===48,'monthly reconciliation');
    verifyReport(array_column($m['tables']['Branch comparison'],'Members')===[32,16],'branches');
    verifyReport($members(['branch'=>2,'gender'=>'Female'])['metrics']['Registered by end']===8,'branch and gender');
    verifyReport($members(['status'=>2])['metrics']['Registered by end']===3,'inactive members');
    verifyReport($members(['age'=>'Under 18'])['metrics']['Registered by end']===0,'age filter');
    $last=$members(['from'=>$dates['last_day'],'to'=>$dates['last_day']])['metrics'];
    verifyReport($last['New registrations']===1 && $last['Registration growth']==='2.1%','inclusive membership and growth');
    verifyReport($members(['from'=>date('Y-m-d')])['metrics']['Earlier cohort active now']==='93.8%','earlier cohort');
    $r=$attendance();
    verifyReport($r['metrics']['Visits']===40 && $r['metrics']['Events with marks']===4,'event totals');
    verifyReport($r['metrics']['Repeat attendees']===20 && $r['metrics']['Unique attendees']===20,'distinct attendees');
    verifyReport($attendance(['branch'=>2])['metrics']['Visits']===20,'event branch');
    verifyReport($attendance(['gender'=>'Female'])['metrics']['Visits']===20,'attendance demographics');
    $day=$db->query('SELECT DATE(EventDateTime) FROM church_event WHERE EventID=1')->fetchColumn();
    verifyReport($attendance(['from'=>$day,'to'=>$day])['metrics']['Visits']===20,'inclusive event dates');
    verifyReport($attendance(['to'=>$dates['last_day']])['metrics']['Visits']===0,'empty period');
    foreach ([['from'=>'2026-02-30'],['branch'=>9999],['from'=>date('Y-m-d'),'to'=>$day],['age'=>'other'],['gender'=>[]]] as $filter)
        rejectReport(fn()=>$attendance($filter),'reject invalid '.array_key_first($filter));
    $db->exec("UPDATE event_attendance SET Status='Absent' WHERE EventID=1 AND MbrID=1");
    $db->exec("UPDATE event_attendance SET Status='Late' WHERE EventID=1 AND MbrID=2");
    $s=$attendance()['metrics'];
    verifyReport($s['Visits']===39 && $s['Late']===1 && $s['Absent']===1 && $s['Repeat attendees']===19,'absent and late rules');
    $db->exec('UPDATE church_event SET Deleted=1 WHERE EventID=1');
    verifyReport($attendance()['metrics']['Visits']===30,'deleted event');
    $db->exec('UPDATE churchmember SET Deleted=1 WHERE MbrID=1');
    verifyReport($members()['metrics']['Registered by end']===47 && $attendance()['metrics']['Visits']===29,'deleted member');
} finally {
    $db->rollBack();
}
verifyReport($attendance()['metrics']['Visits']===40 && $members()['metrics']['Registered by end']===48,'rollback');
