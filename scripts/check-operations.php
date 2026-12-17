<?php
declare(strict_types=1);

use AliveChMS\Core\Operations\Operations;
use AliveChMS\Core\Identity\PermissionCatalog;

if (PHP_SAPI!=='cli') { http_response_code(404); exit; }
$root=dirname(__DIR__);
require $root.'/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
if ($_ENV['APP_ENV']!=='development' || !in_array($_ENV['DB_HOST'],['localhost','127.0.0.1'],true)) throw new RuntimeException('Local only');
$db=AliveChMS\Core\System\Database::getInstance()->getConnection();
if (!$db->query("SELECT 1 FROM migration WHERE MigrationName='demo.seed.v1'")->fetchColumn()) throw new RuntimeException('Demo required');
function verifyOperation(bool $value,string $label): void {
    if (!$value) throw new RuntimeException($label);
    echo "PASS $label\n";
}
function rejectOperation(callable $operation,string $label): void {
    try { $operation(); } catch (DomainException) { verifyOperation(true,$label); return; }
    throw new RuntimeException($label);
}
$ops=new Operations($db,1,1);
$other=new Operations($db,1,33);
$today=date('Y-m-d');
$counts=fn()=>array_map(fn($t)=>(int)$db->query("SELECT COUNT(*) FROM $t")->fetchColumn(),[
    'visitor','visitor_visit','visitor_followup','churchmember','member_milestone','member_volunteer_role','event_attendance',
    'event_volunteer','asset','asset_maintenance','sermon','document','document_content','communication','communication_delivery',
    'communication_template','audit_log','operational_archive']);
$before=$counts();
$db->beginTransaction();
try {
    $catalog=$db->query("SELECT PermissionName,CategoryName FROM permission JOIN permission_category USING(CategoryID)")->fetchAll(PDO::FETCH_KEY_PAIR);
    foreach (Operations::MODULES as $module=>[,, $view,$actions]) {
        foreach ([$view,...array_values($actions)] as $permission) {
            if (($catalog[$permission]??null)!==PermissionCatalog::group($permission)) throw new RuntimeException($permission);
        }
        $ops->catalog($module);
        $ops->listing($module,1);
        verifyOperation(true,"$module list, choices and permissions");
    }
    $create=fn($m,$data)=>$ops->change($m,'create',0,$data);
    $change=fn($m,$action,$id,$data=[])=>$ops->change($m,$action,$id,$data);
    $get=fn($m,$id,$event=0)=>array_column($ops->listing($m,$event),null,Operations::MODULES[$m][1])[$id]??null;
    $v=['FirstName'=>'Demo','LastName'=>'Check'.bin2hex(random_bytes(4)),'FirstVisitDate'=>date('Y-m-d',strtotime('-4 days')),'BranchID'=>1];
    $id=$create('visitors',$v);
    $change('visitors','edit',$id,$v+['Source'=>'Invite']);
    verifyOperation(count($ops->timeline($id))===1 && $get('visitors',$id)['Source']==='Invite','first visit and edit');
    $change('visitors','visit',$id,['VisitDate'=>$today]);
    rejectOperation(fn()=>$change('visitors','visit',$id,['VisitDate'=>$today]),'duplicate visit');
    $change('visitors','follow',$id,['FollowUpType'=>'Phone','FollowUpDate'=>$today,'Notes'=>'Called','NextFollowUpDate'=>date('Y-m-d',strtotime('+2 days'))]);
    verifyOperation(count($ops->timeline($id))===3 && $get('visitors',$id)['VisitCount']==2,'visit and follow-up timeline');
    rejectOperation(fn()=>$change('visitors','convert',$id,['ConvertedToMemberID'=>33]),'wrong branch conversion');
    $change('visitors','convert',$id,['MbrGender'=>'Female','MshipTypeID'=>1]);
    verifyOperation($get('visitors',$id)['ConvertedToMemberID']>48,'member creation');
    rejectOperation(fn()=>$change('visitors','convert',$id,['ConvertedToMemberID'=>1]),'double conversion');
    $id=$create('visitors',$v);
    $change('visitors','convert',$id,['ConvertedToMemberID'=>2]);
    verifyOperation($get('visitors',$id)['ConvertedToMemberID']==2,'existing member link');
    $change('visitors','archive',$id);
    verifyOperation(!$get('visitors',$id),'visitor archive');
    $id=$create('milestones',['MbrID'=>2,'MilestoneTypeID'=>1,'MilestoneDate'=>$today]);
    verifyOperation($get('milestones',$id)['TypeName']==='Baptism','member milestone');
    $change('milestones','archive',$id);
    verifyOperation(!$get('milestones',$id),'milestone archive');
    $role=['MbrID'=>6,'VolunteerRoleID'=>1,'StartDate'=>'2025-01-01'];
    $id=$create('volunteers',$role);
    rejectOperation(fn()=>$create('volunteers',$role),'duplicate qualification');
    $aid=$create('assignments',['EventID'=>1,'Status'=>'Assigned']+$role);
    verifyOperation($get('assignments',$aid,1)['Status']==='Assigned','qualified volunteer');
    $change('assignments','edit',$aid,['Status'=>'Cancelled']+$role);
    verifyOperation($get('assignments',$aid,1)['Status']==='Cancelled','cancel assignment');
    $change('volunteers','end',$id);
    verifyOperation($get('volunteers',$id)['Status']==='Ended','end qualification');
    rejectOperation(fn()=>$create('assignments',['EventID'=>1,'Status'=>'Assigned']+$role),'inactive qualification');
    $mark=['member_id'=>11,'status'=>'Present'];
    $ops->attendance(1,[$mark]);
    verifyOperation(array_column($ops->listing('attendance',1),'Status','MbrID')[11]==='Present','single attendance');
    $ops->attendance(1,[['member_id'=>11,'status'=>'Absent'],['member_id'=>12,'status'=>'Late']]);
    $marks=array_column($ops->listing('attendance',1),null,'MbrID');
    verifyOperation($marks[11]['CheckInTime']===null && $marks[12]['Status']==='Late','bulk attendance and correction');
    rejectOperation(fn()=>$ops->attendance(1,[$mark,$mark]),'duplicate marks');
    $asset=['AssetName'=>'Spare piano','AssetConditionID'=>1,'AssetStatusID'=>1,'AcquisitionDate'=>$today,'BranchID'=>1,'SerialNumber'=>'CHECK-'.bin2hex(random_bytes(4))];
    $id=$create('assets',$asset);
    rejectOperation(fn()=>$create('assets',$asset),'duplicate serial');
    $change('assets','edit',$id,['AssetStatusID'=>3]+$asset);
    verifyOperation($get('assets',$id)['StatusName']==='Retired','retire asset');
    $service=['AssetID'=>$id,'Description'=>'Test condition','MaintenanceType'=>'Inspection','MaintenanceDate'=>$today,'Cost'=>'50.25'];
    rejectOperation(fn()=>$create('maintenance',$service+['NextMaintenanceDate'=>$today]),'invalid service schedule');
    $mid=$create('maintenance',$service);
    $change('maintenance','edit',$mid,['Cost'=>'25.50']+$service);
    verifyOperation((float)$get('maintenance',$mid)['Cost']===25.5,'asset service and cost correction');
    $sermon=['Title'=>'Hope','SermonDate'=>$today,'AudioURL'=>'https://example.invalid/audio.mp3'];
    rejectOperation(fn()=>$create('sermons',['AudioURL'=>'invalid']+$sermon),'invalid media link');
    $id=$create('sermons',$sermon);
    $change('sermons','edit',$id,$sermon+['Speaker'=>'Pastor']);
    verifyOperation($get('sermons',$id)['Speaker']==='Pastor','sermon metadata');
    $change('sermons','archive',$id);
    verifyOperation(!$get('sermons',$id),'sermon archive');
    $doc=['DocumentName'=>'Test minutes','CategoryID'=>1,'Visibility'=>'Private'];
    $upload=['name'=>'minutes.txt','content'=>'Minutes from the meeting.'];
    rejectOperation(fn()=>$ops->change('documents','create',0,$doc,false,['name'=>'invalid.pdf']+$upload),'file content mismatch');
    $id=$ops->change('documents','create',0,$doc,false,$upload);
    verifyOperation($ops->download($id,false)['Content']===$upload['content'],'document round trip');
    rejectOperation(fn()=>$other->download($id,false),'private visibility');
    $change('documents','edit',$id,['Visibility'=>'Branch']+$doc);
    rejectOperation(fn()=>$other->download($id,false),'branch visibility');
    $change('documents','edit',$id,['Visibility'=>'Church']+$doc);
    verifyOperation($other->download($id,false)['OriginalName']==='minutes.txt','church visibility');
    rejectOperation(fn()=>$other->change('documents','archive',$id,[]),'ownership');
    $change('documents','archive',$id);
    rejectOperation(fn()=>$ops->download($id,true),'archived document');
    $id=$create('templates',['TemplateName'=>'Greeting','TemplateType'=>'Email','MessageBody'=>'Welcome']);
    verifyOperation($get('templates',$id)['MessageBody']==='Welcome','template');
    // The conversion above added one active Adenta member within this transaction.
    foreach (['Member'=>1,'Branch'=>31,'Group'=>null,'All'=>46] as $target=>$expected) {
        $draft=['Title'=>'Welcome','Message'=>'Local test','ChannelID'=>1,'TargetType'=>$target,'Target'.$target.'ID'=>1];
        $mid=$create('messages',$draft);
        $change('messages','edit',$mid,['Title'=>'Edited']+$draft);
        $change('messages','simulate',$mid);
        $result=$get('messages',$mid);
        verifyOperation($result['StatusName']==='Simulated' && ($expected===null?$result['TotalRecipients']>0:$result['TotalRecipients']==$expected),"simulate $target");
        rejectOperation(fn()=>$change('messages','simulate',$mid),'prevent duplicate delivery');
    }
    verifyOperation(count($ops->listing('history'))>75 && !$db->query("SELECT 1 FROM communication_delivery WHERE Status='Pending'")->fetchColumn(),'delivery history outside queue');
    $repo=new AliveChMS\Core\Operations\CommunicationRepository();
    verifyOperation($repo->getDeliveriesForUser(1,10,0)['total']===0,'simulation excluded from inbox');
    $draftId=$create('messages',['Title'=>'Rollback only','Message'=>'Test','ChannelID'=>3,'TargetType'=>'Member','TargetMemberID'=>1]);
    $_ENV['OPERATIONS_LIVE_DELIVERY']='false';
    rejectOperation(fn()=>$change('messages','send',$draftId),'live delivery disabled');
    // Check queue compatibility only inside this uncommitted CLI transaction. No worker is run.
    $_ENV['OPERATIONS_LIVE_DELIVERY']='true';
    $change('messages','send',$draftId);
    verifyOperation(count($repo->pendingDeliveries())===1 && $repo->getDeliveriesForUser(1,10,0)['total']===1,'queue and inbox isolation');
    verifyOperation($counts()[16]>$before[16],'audit entries');
} finally { $db->rollBack(); }
verifyOperation($counts()===$before,'rollback');
