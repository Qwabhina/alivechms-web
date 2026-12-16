<?php
declare(strict_types=1);

use AliveChMS\Core\System\SettingsManagement;
use AliveChMS\Core\Identity\PermissionCatalog;

if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
if ($_ENV['APP_ENV']!=='development' || !in_array($_ENV['DB_HOST'],['localhost','127.0.0.1'],true)) throw new RuntimeException('Local only');
$db=new PDO('mysql:host='.$_ENV['DB_HOST'].';dbname='.$_ENV['DB_NAME'].';charset=utf8mb4',$_ENV['DB_USER'],$_ENV['DB_PASS'],
    [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_EMULATE_PREPARES=>false]);
if (!$db->query("SELECT 1 FROM migration WHERE MigrationName='demo.seed.v1'")->fetchColumn()) throw new RuntimeException('Demo required');
function verifySetting(bool $value,string $label): void {
    if (!$value) throw new RuntimeException($label);
    echo "PASS $label\n";
}
function rejectSetting(callable $operation,string $label): void {
    try { $operation(); } catch (DomainException) { verifySetting(true,$label); return; }
    throw new RuntimeException($label);
}
$m=new SettingsManagement($db,1,1);
$token='Fixture'.bin2hex(random_bytes(4));
$before=[count($m->branches()),count($m->years())];
$db->beginTransaction();
try {
    $catalog=$db->query('SELECT PermissionName,CategoryName FROM permission LEFT JOIN permission_category USING(CategoryID) WHERE IsActive=1')->fetchAll(PDO::FETCH_KEY_PAIR);
    verifySetting(!array_diff(array_keys(PermissionCatalog::SETTINGS),array_keys($catalog)),'settings catalog');
    foreach ($catalog as $grant=>$category) {
        if (PermissionCatalog::group($grant) && PermissionCatalog::group($grant)!==$category) throw new RuntimeException($grant);
    }
    verifySetting(true,'module grouping');
    $id=$m->saveBranch(0,['branch_name'=>$token,'branch_code'=>$token,'time_zone'=>'Africa/Accra']);
    $m->saveBranch($id,['branch_name'=>$token.' edited','branch_email'=>'test@example.invalid']);
    verifySetting(array_column($m->branches(),'BranchName','BranchID')[$id]===$token.' edited','branch create and edit');
    rejectSetting(fn()=>$m->saveBranch(0,['branch_name'=>'Other','branch_code'=>$token]),'duplicate branch code');
    rejectSetting(fn()=>$m->saveBranch($id,['time_zone'=>'invalid']),'invalid time zone');
    rejectSetting(fn()=>$m->setBranchActive(1,false),'protect populated branch');
    $m->setBranchActive($id,false);
    $data=['branch_id'=>$id,'year_name'=>'Test year','start_date'=>'2026-01-01','end_date'=>'2026-12-31'];
    rejectSetting(fn()=>$m->saveYear(0,$data),'inactive branch');
    $m->setBranchActive($id,true);
    rejectSetting(fn()=>$m->saveYear(0,['end_date'=>'2026-02-30']+$data),'invalid calendar date');
    rejectSetting(fn()=>$m->saveYear(0,['end_date'=>'2025-12-01']+$data),'reversed range');
    $first=$m->saveYear(0,$data);
    $m->saveYear($first,['name'=>'Revised']);
    verifySetting(array_column($m->years(),'FiscalYearName','FiscalYearID')[$first]==='Revised','draft edit');
    rejectSetting(fn()=>$m->saveYear(0,['start_date'=>'2026-12-31','end_date'=>'2027-12-31']+$data),'inclusive overlap');
    $m->transition($first,'activate');
    rejectSetting(fn()=>$m->transition($first,'delete'),'protect active period');
    rejectSetting(fn()=>$m->saveYear($first,$data),'protect active dates');
    $next=['start_date'=>'2027-01-01','end_date'=>'2027-12-31']+$data;
    $second=$m->saveYear(0,$next);
    rejectSetting(fn()=>$m->transition($second,'activate'),'one active year per branch');
    $m->transition($first,'close');
    rejectSetting(fn()=>$m->transition($first,'activate'),'closed period remains closed');
    $m->transition($second,'delete');
    verifySetting(!in_array($second,array_column($m->years(),'FiscalYearID')),'unused draft deletion');
    $m->transition($m->saveYear(0,$next),'activate');
    verifySetting(count($m->years())===$before[1]+2,'branch-specific rollover');
    rejectSetting(fn()=>$m->deleteValue('membership_status',1),'protected membership status');
    rejectSetting(fn()=>$m->deleteValue('payment_method',1),'linked payment method');
    rejectSetting(fn()=>$m->values('unknown'),'unknown list');
    foreach ($m->catalog() as $list) {
        $key=$list['key'];
        $initial=count($m->values($key));
        $sample=['name'=>$token,'description'=>'Check','extra'=>$key==='budget_item_category'?'Expense':1,'position'=>3];
        $item=$m->saveValue($key,0,$sample);
        try { $m->saveValue($key,0,$sample); throw new RuntimeException('Duplicate '.$key); } catch (DomainException) {}
        $m->saveValue($key,$item,['name'=>$token.' edited','active'=>false]);
        $row=array_column($m->values($key),null,'id')[$item];
        if ($row['name']!==$token.' edited' || ($list['active'] && $row['active'])) throw new RuntimeException('Edit '.$key);
        $m->deleteValue($key,$item);
        verifySetting(count($m->values($key))===$initial,$key);
    }
    verifySetting((bool)$db->query("SELECT 1 FROM audit_log WHERE entity_type='Branch' AND entity_id=$id AND action='BRANCH_ARCHIVED'")->fetchColumn(),'audit history');
} finally { $db->rollBack(); }
verifySetting([count($m->branches()),count($m->years())]===$before && !$db->query("SELECT 1 FROM audit_log WHERE entity_type='Branch' AND entity_id=$id")->fetchColumn(),'rollback');
