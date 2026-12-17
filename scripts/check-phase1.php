<?php
declare(strict_types=1);

use AliveChMS\Core\Financial\ReportingRepository;
use AliveChMS\Core\Identity\PermissionCache;
use AliveChMS\Core\Identity\RBACRepository;
use AliveChMS\Core\Operations\CommunicationRepository;
use AliveChMS\Core\Operations\Event;
use AliveChMS\Core\Operations\EventRepository;
use AliveChMS\Core\Operations\GroupRepository;
use AliveChMS\Core\Operations\ReportingRepository as Dashboard;
use AliveChMS\Core\People\MembershipType;
use AliveChMS\Core\System\Database;

if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
// The optional CLI sign-in sets a CSRF cookie before output.
ob_start();
set_error_handler(static function(int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) return false;
    throw new ErrorException($message, 0, $severity, $file, $line);
});
$root = dirname(__DIR__);
require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
$copy = $argv[1] ?? '';
if ($_ENV['APP_ENV'] !== 'development' || !in_array($_ENV['DB_HOST'], ['localhost','127.0.0.1'], true)
    || ($copy !== '' && !preg_match('/^alivechms_phase1_[0-9]+$/D', $copy))) {
    throw new RuntimeException('Local development demo or phase 1 copy only');
}
if ($copy !== '') $_ENV['DB_NAME'] = $copy;
$db = Database::getInstance()->getConnection();
if ($db->query('SELECT DATABASE()')->fetchColumn() !== $_ENV['DB_NAME']
    || !$db->query("SELECT 1 FROM migration WHERE MigrationName='demo.seed.v1'")->fetchColumn()) {
    throw new RuntimeException('Wrong database or missing demo marker');
}
$failed = 0;
function check(string $case, callable $test): void
{
    global $failed;
    try {
        if (!$test()) throw new RuntimeException('unexpected result');
        echo "PASS $case\n";
    } catch (Throwable $e) {
        ++$failed;
        echo "FAIL $case ".substr($e->getMessage(),0,125)."\n";
    }
}
if ($copy === '') $db->exec('SET TRANSACTION READ ONLY');
$db->beginTransaction();
try {
    $approved = getenv('CHECK_CURRENT_EXPENSES')==='1'
        ? (float)$db->query("SELECT SUM(ExpAmount) FROM expense WHERE FiscalYearID=1 AND ApprovalStatus='Approved' AND Deleted=0")->fetchColumn()
        : 3210;
    $events = new EventRepository();
    $groups = new GroupRepository();
    $reports = new ReportingRepository();
    $messages = new CommunicationRepository();
    $dashboard = new Dashboard();
    check('event detail', fn()=> $events->findById(1)['EventName']==='Adenta Thanksgiving Service');
    check('event pagination', function() use ($events) {
        $list=$events->findAll(2,1,['branch_id'=>2]);
        return $list['total']==4 && count($list['data'])===2 && min(array_column($list['data'],'EventID'))>4;
    });
    check('inclusive event date', function() use ($events,$db) {
        $date=$db->query('SELECT DATE(EventDateTime) FROM church_event WHERE EventID=1')->fetchColumn();
        $list=$events->findAll(10,0,['start_date'=>$date,'end_date'=>$date]);
        return $list['total']==2 && count($list['data'])===2;
    });
    check('event search',fn()=> $events->findAll(10,0,['search'=>'Workshop'])['total']==2);
    check('event response fields',function(){
        $r=Event::getAll(1,10,['sort_by'=>'EventName','sort_dir'=>'ASC'])['data'][0];
        return $r['EventName']==='Adenta Choir Workshop' && $r['StartTime']==='09:00:00'
            && $r['EventDate']===substr($r['EventDateTime'],0,10);
    });
    check('group count aliases',fn()=>AliveChMS\Core\Operations\Group::getAll()['data'][0]['TotalMembers']===8);
    check('group name', fn()=> $groups->findAll(1,0,['name'=>'Choir'])['total']===2);
    check('group type', fn()=> $groups->findAll(10,0,['type_id'=>999])['total']===0);
    check('combined group filters', fn()=> $groups->findAll(10,0,['name'=>'Tema','type_id'=>2])['total']===1);
    check('budget vs actual',function()use($reports,$approved){
        $r=$reports->getBudgetVsActual(1);
        return array_sum(array_column($r['budget'],'total'))==24000 && array_sum(array_column($r['actual'],'total'))==$approved;
    });
    check('expense summary',fn()=>count($reports->getExpenseSummary(2)['budget'])===4);
    check('group recipients',fn()=>count($messages->getGroupMembers(1))===8);
    check('delivery lookup without dispatch',fn()=> $messages->pendingDeliveries()===[]);
    check('dashboard totals', function()use($dashboard,$approved){
        $r=$dashboard->getFinanceOverview(1,1);
        return $r['income']==8295 && $r['expenses']==$approved && $dashboard->getDashboardStats(1)['total']==32;
    });
    check('member search',fn()=>AliveChMS\Core\People\Member::getAll(1,10,['search'=>'Mensah'])['pagination']['total']==2);
    check('contribution year',fn()=>AliveChMS\Core\Financial\Contribution::getAll(1,10,['fiscal_year_id'=>1])['pagination']['total']==60);
    check('membership lookup paging',fn()=>MembershipType::getAll(2,1)['data'][0]['MshipTypeName']==='Associate'
        && MembershipType::getAll(1,10,['name'=>'full'])['pagination']['total']===1);
    check('permissions',function()use($db){
        $grants = (new RBACRepository())->getUserPermissions(1);
        $catalog = $db->query('SELECT PermissionName FROM permission WHERE IsActive=1 ORDER BY PermissionName')->fetchAll(PDO::FETCH_COLUMN);
        $required = ['reports.view','reports.super_admin','roles.manage','users.manage','audit.view','branches.view','fiscal_years.view','reference_data.view'];
        return count($catalog) >= 57 && $grants === $catalog && !array_diff($required,$grants);
    });
    if ($copy !== '') {
        if (in_array('--login', $argv, true)) {
            check('signed-in event lifecycle',function(){
                $auth=AliveChMS\Core\Identity\Auth::login('admin',rtrim((string)fgets(STDIN),"\r\n"),false,false);
                $_SERVER['HTTP_AUTHORIZATION']='Bearer '.$auth['access_token'];
                $id=Event::create(['event_title'=>'Test workshop','event_date'=>'2027-01-02',
                    'start_time'=>'09:00','end_time'=>'11:00','max_attendees'=>10])['event_id'];
                Event::update($id,['event_title'=>'Updated workshop','event_date'=>'2027-01-03','location'=>'Test hall']);
                $event=Event::get($id);
                Event::delete($id);
                return $event['EventName']==='Updated workshop' && $event['Location']==='Test hall'
                    && $event['EndDateTime']==='2027-01-03 11:00:00' && $event['MaxAttendees']==10
                    && $event['BranchID']==1 && $event['CreatedBy']==1;
            });
        }
        check('membership type lifecycle',function(){
            $id=MembershipType::create(['type_name'=>'Phase 1 demo'])['type_id'];
            $updated=MembershipType::update($id,['name'=>'Phase 1 edited']);
            $row=MembershipType::get($id);
            $deleted=MembershipType::delete($id);
            return $updated['type_id']===$id && $row['MshipTypeName']==='Phase 1 edited'
                && $deleted['type_id']===$id && !MembershipType::get($id)['IsActive'];
        });
        check('permission cache parity',function(){
            PermissionCache::invalidateRole(1);
            return PermissionCache::getUserPermissions(1)===(new RBACRepository())->getUserPermissions(1);
        });
        check('attendance insert and correction',function()use($db,$events){
            Event::recordAttendance(3,1,'Absent');
            if ($events->getAttendanceStats(3)[0]['total']!=0) return false;
            Event::recordAttendance(3,1,'Late');
            Event::recordBulkAttendance(3,[2,3]);
            return $db->query("SELECT Status FROM event_attendance WHERE EventID=3 AND MbrID=1")->fetchColumn()==='Late'
                && $events->getAttendanceStats(3)[0]['total']==3;
        });
        check('soft deletion and dashboard',function()use($events,$dashboard,$db){
            $db->exec('UPDATE church_event SET EventDateTime=NOW()+INTERVAL 1 YEAR WHERE EventID=4');
            $before=$dashboard->getUpcomingEventsCount(1);
            Event::delete(4);
            return $events->findById(4)===null && $events->findAll(10,0)['total']==7
                && $dashboard->getUpcomingEventsCount(1)===$before-1;
        });
        check('channel and phone joins',function()use($messages){
            $channel=$messages->channelId('InApp');
            $id=$messages->create(['TargetType'=>'Member','Title'=>'Test','Message'=>'Test',
                'SentBy'=>1,'TargetMemberID'=>1,'ChannelID'=>$channel,'StatusID'=>$messages->pendingStatusId()]);
            $messages->createDelivery(['CommID'=>$id,'MbrID'=>1,'ChannelID'=>$channel,'Status'=>'Pending']);
            $rows=$messages->pendingDeliveries();
            return count($rows)===1 && $rows[0]['Channel']==='InApp'
                && $rows[0]['MbrPhoneNumber']==='0000000001';
        });
        check('inactive recipient excluded',function()use($messages,$db){
            $db->exec('UPDATE group_member SET IsActive=0 WHERE GroupID=1 AND MbrID=1');
            return count($messages->getGroupMembers(1))===7;
        });
    }
} finally {
    $db->rollBack();
    if (session_status() === PHP_SESSION_ACTIVE) session_destroy();
}
exit($failed ? 1 : 0);
