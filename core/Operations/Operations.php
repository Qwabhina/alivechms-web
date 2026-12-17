<?php
declare(strict_types=1);

namespace AliveChMS\Core\Operations;

use AliveChMS\Core\Identity\Administration;
use DomainException;

final class Operations extends Administration
{
    // Table, key, read permission and allowed write commands. Never accept SQL identifiers from requests.
    public const MODULES=[
        'visitors'=>['visitor','VisitorID','visitors.view',[
            'create'=>'visitors.create','edit'=>'visitors.edit','archive'=>'visitors.delete',
            'visit'=>'visitors.visit','follow'=>'visitors.follow','convert'=>'visitors.convert']],
        'milestones'=>['member_milestone','MilestoneID','milestones.view',[
            'create'=>'milestones.create','edit'=>'milestones.edit','archive'=>'milestones.archive']],
        'volunteers'=>['member_volunteer_role','MemberVolunteerRoleID','volunteers.view',[
            'create'=>'volunteers.create','edit'=>'volunteers.edit','end'=>'volunteers.end']],
        'assets'=>['asset','AssetID','assets.view',['create'=>'assets.create','edit'=>'assets.edit']],
        'maintenance'=>['asset_maintenance','MaintenanceID','maintenance.view',['create'=>'maintenance.create','edit'=>'maintenance.edit']],
        'sermons'=>['sermon','SermonID','sermons.view',['create'=>'sermons.create','edit'=>'sermons.edit','archive'=>'sermons.archive']],
        'documents'=>['document','DocumentID','documents.view',[
            'create'=>'documents.upload','edit'=>'documents.edit','archive'=>'documents.delete','download'=>'documents.download']],
        'templates'=>['communication_template','TemplateID','templates.view',[
            'create'=>'templates.create','edit'=>'templates.edit','archive'=>'templates.archive']],
        'messages'=>['communication','CommID','communications.view',[
            'create'=>'communications.create','edit'=>'communications.edit','simulate'=>'communications.simulate','send'=>'communications.send']],
        'history'=>['communication_delivery','DeliveryID','communications.history',[]],
        'attendance'=>['church_event','EventID','attendance.view',['record'=>'attendance.record']],
        'assignments'=>['event_volunteer','AssignmentID','events.view',['create'=>'events.assign','edit'=>'events.assign']],
    ];

    // Required fields end in !. Named lists are validated again on every write.
    public const FORMS=[
        'visitors'=>['FirstName'=>'100!','LastName'=>'100!','BranchID'=>'branches!','FirstVisitDate'=>'date!',
            'EmailAddress'=>'email','PhoneNumber'=>'20','Source'=>'100','AssignedFollowUpPerson'=>'members','Notes'=>'memo'],
        'visit'=>['VisitDate'=>'date!','EventID'=>'events','Notes'=>'memo'],
        'follow'=>['FollowUpType'=>'methods!','FollowUpDate'=>'date!','NextFollowUpDate'=>'date','Notes'=>'memo!'],
        'convert'=>['ConvertedToMemberID'=>'members','MbrGender'=>'genders','MshipTypeID'=>'membershipTypes'],
        'milestones'=>['MbrID'=>'members!','MilestoneTypeID'=>'milestoneTypes!','MilestoneDate'=>'date!',
            'Location'=>'300','OfficiatingPastor'=>'200','CertificateNumber'=>'100','Notes'=>'memo'],
        'volunteers'=>['MbrID'=>'members!','VolunteerRoleID'=>'roles!','StartDate'=>'date!','EndDate'=>'date','Notes'=>'memo'],
        'assignments'=>['MbrID'=>'members!','VolunteerRoleID'=>'roles!','Status'=>'assignmentStatuses!'],
        'assets'=>['AssetName'=>'200!','BranchID'=>'branches!','AssetConditionID'=>'conditions!','AssetStatusID'=>'assetStatuses!',
            'SerialNumber'=>'100','Location'=>'300','AssignedTo'=>'members','AcquisitionDate'=>'date!','AcquisitionType'=>'acquisitions',
            'AcquisitionValue'=>'money','CurrentValue'=>'money','AssetDescription'=>'memo'],
        'maintenance'=>['AssetID'=>'assets!','MaintenanceType'=>'100!','MaintenanceDate'=>'date!','PerformedBy'=>'200',
            'Cost'=>'money','NextMaintenanceDate'=>'date','Description'=>'memo!'],
        'sermons'=>['Title'=>'300!','SermonDate'=>'date!','Speaker'=>'200','BibleText'=>'300','EventID'=>'events',
            'AudioURL'=>'url','VideoURL'=>'url','TranscriptURL'=>'url','Description'=>'memo'],
        'documents'=>['DocumentName'=>'300!','CategoryID'=>'categories!','Visibility'=>'visibility!','DocumentDescription'=>'memo'],
        'templates'=>['TemplateName'=>'200!','TemplateType'=>'formats!','Subject'=>'300','MessageBody'=>'memo!'],
        'messages'=>['Title'=>'300!','ChannelID'=>'channels!','TargetType'=>'audiences!','TargetBranchID'=>'branches',
            'TargetGroupID'=>'groups','TargetMemberID'=>'members','Message'=>'memo!'],
    ];

    private const OPTIONS=[
        'branches'=>'SELECT BranchID id,BranchName label FROM branch WHERE IsActive=1',
        'members'=>"SELECT MbrID id,CONCAT_WS(' ',MbrFirstName,MbrFamilyName,MbrUniqueID) label FROM churchmember WHERE Deleted=0",
        'roles'=>'SELECT VolunteerRoleID id,RoleName label FROM volunteer_role WHERE IsActive=1',
        'milestoneTypes'=>'SELECT MilestoneTypeID id,TypeName label FROM milestone_type WHERE IsActive=1',
        'events'=>"SELECT EventID id,CONCAT(EventName,' · ',DATE(EventDateTime)) label FROM church_event WHERE Deleted=0",
        'conditions'=>'SELECT ConditionID id,ConditionName label FROM asset_condition',
        'assetStatuses'=>'SELECT StatusID id,StatusName label FROM asset_status',
        'assets'=>"SELECT AssetID id,CONCAT(AssetName,' · #',AssetID) label FROM asset",
        'categories'=>'SELECT CategoryID id,CategoryName label FROM document_category',
        'channels'=>'SELECT ChannelID id,ChannelName label FROM communication_channel WHERE IsActive=1',
        'groups'=>'SELECT GroupID id,GroupName label FROM church_group WHERE Deleted=0 AND IsActive=1',
        'genders'=>['Male','Female','Other'],
        'membershipTypes'=>'SELECT MshipTypeID id,MshipTypeName label FROM membership_type WHERE IsActive=1 AND RequiresApproval=0',
        'methods'=>['Phone','Visit','Email','SMS','In person'],
        'acquisitions'=>['Purchased','Donated','Leased'],
        'assignmentStatuses'=>['Assigned','Confirmed','Completed','Cancelled'],
        'audiences'=>['Member','Branch','Group','All'],
        'visibility'=>['Private','Branch','Church'],
        'formats'=>['Email','SMS','In-App'],
    ];

    private function one(string $sql,array $args=[]): array
    {
        return $this->rows($sql,$args)[0] ?? throw new DomainException('Record unavailable. Refresh and try again.');
    }

    private function home(): int
    {
        return \AliveChMS\Core\Identity\BranchAccess::branch() ?? (int)$this->one('SELECT BranchID FROM churchmember WHERE MbrID=? AND Deleted=0',[$this->member])['BranchID'];
    }

    public function catalog(string $module,bool $includeMembers=true): array
    {
        $keys=$module==='visitors'?['visitors','visit','follow','convert']:[$module];
        $fields=$options=[];
        foreach ($keys as $key) {
            $fields[$key]=self::FORMS[$key] ?? [];
            foreach ($fields[$key] as $spec) {
                $name=rtrim($spec,'!');
                if (!isset(self::OPTIONS[$name]) || isset($options[$name]) || ($name==='members' && !$includeMembers)) continue;
                $source=self::OPTIONS[$name];
                $options[$name]=is_array($source)?array_map(fn($v)=>['id'=>$v,'label'=>$v],$source):$this->rows($source.' ORDER BY label');
            }
        }
        return compact('fields','options');
    }

    private function validate(string $form,array $data): array
    {
        $clean=[];
        foreach (self::FORMS[$form] as $field=>$spec) {
            $value=$data[$field] ?? '';
            if (!is_scalar($value) || is_bool($value)) throw new DomainException("Invalid $field.");
            $value=trim((string)$value);
            if ($value==='') {
                if (str_ends_with($spec,'!')) throw new DomainException("$field is required.");
                $clean[$field]=null;
                continue;
            }
            $type=rtrim($spec,'!');
            $source=self::OPTIONS[$type] ?? null;
            $valid=match (true) {
                is_array($source)=>in_array($value,$source,true),
                is_string($source)=>ctype_digit($value) && $this->rows("SELECT 1 FROM ($source) choices WHERE id=?",[$value]),
                $type==='date'=>preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m) && checkdate((int)$m[2],(int)$m[3],(int)$m[1]),
                $type==='email'=>strlen($value)<=150 && filter_var($value,FILTER_VALIDATE_EMAIL),
                $type==='money'=>preg_match('/^\d{1,8}(\.\d{1,2})?$/D',$value),
                $type==='url'=>strlen($value)<=500 && preg_match('~^https?://~i',$value) && filter_var($value,FILTER_VALIDATE_URL),
                default=>mb_strlen($value)<=($type==='memo'?6000:(int)$type)
            };
            if (!$valid) throw new DomainException("Invalid value for $field.");
            $clean[$field]=$value;
        }
        return $clean;
    }

    private function visible(bool $administrator): string
    {
        if ($administrator) return '1=1';
        return "(x.UploadedBy=$this->member OR f.Visibility='Church' OR (f.Visibility='Branch' AND x.BranchID=".$this->home()."))";
    }

    public function listing(string $module,int $event=0,bool $administrator=false): array
    {
        [$table,$key]=self::MODULES[$module];
        $name="CONCAT_WS(' ',m.MbrFirstName,m.MbrFamilyName) MemberName";
        $person='JOIN churchmember m ON x.MbrID=m.MbrID AND m.Deleted=0';
        $fields='x.*';
        $join='';
        $where="NOT EXISTS (SELECT 1 FROM operational_archive ar WHERE ar.ModuleName=? AND ar.RecordID=x.$key)";
        $args=[$module];
        $order="x.$key DESC";
        switch ($module) {
            case 'attendance':
                return $this->register($event);
            case 'visitors':
                $fields.=',b.BranchName,(SELECT COUNT(*) FROM visitor_followup WHERE VisitorID=x.VisitorID) ContactCount,(SELECT NextFollowUpDate FROM visitor_followup WHERE VisitorID=x.VisitorID
                    ORDER BY FollowUpDate DESC,FollowUpID DESC LIMIT 1) NextFollowUpDate';
                $join='JOIN branch b USING(BranchID)';
                break;
            case 'milestones':
                $fields.=", $name,t.TypeName,b.BranchName";
                $join="$person JOIN milestone_type t ON t.MilestoneTypeID=x.MilestoneTypeID JOIN branch b ON m.BranchID=b.BranchID";
                $where.=' AND x.Deleted=0';
                $order='x.MilestoneDate DESC,x.MilestoneID DESC';
                break;
            case 'volunteers':
            case 'assignments':
                $fields.=", $name,r.RoleName,b.BranchName";
                $join="$person JOIN volunteer_role r ON r.VolunteerRoleID=x.VolunteerRoleID JOIN branch b ON m.BranchID=b.BranchID";
                if ($module==='assignments') {
                    $where.=' AND x.EventID=?';
                    $args[]=$event;
                } else {
                    $fields.=",CASE WHEN x.IsActive=0 OR x.EndDate<CURDATE() THEN 'Ended'
                        WHEN x.StartDate>CURDATE() THEN 'Scheduled' ELSE 'Active' END Status";
                }
                break;
            case 'assets':
                $fields.=',b.BranchName,c.ConditionName,s.StatusName';
                $join='JOIN branch b USING(BranchID) JOIN asset_condition c ON x.AssetConditionID=c.ConditionID JOIN asset_status s ON x.AssetStatusID=s.StatusID';
                break;
            case 'maintenance':
                $fields.=',a.AssetName,b.BranchName';
                $join='JOIN asset a USING(AssetID) JOIN branch b ON a.BranchID=b.BranchID';
                $order='x.MaintenanceDate DESC,x.MaintenanceID DESC';
                break;
            case 'documents':
                $fields.=',f.Visibility,f.OriginalName,c.CategoryName,b.BranchName';
                $join='JOIN document_content f USING(DocumentID) LEFT JOIN document_category c USING(CategoryID) LEFT JOIN branch b USING(BranchID)';
                $where.=' AND '.$this->visible($administrator);
                break;
            case 'sermons':
                $order='x.SermonDate DESC,x.SermonID DESC';
                break;
            case 'messages':
                $fields.=',s.StatusName,c.ChannelName';
                $join='JOIN communication_status s USING(StatusID) JOIN communication_channel c USING(ChannelID)';
                break;
            case 'history':
                $fields.=", $name,c.Title,ch.ChannelName";
                $join="LEFT JOIN churchmember m ON x.MbrID=m.MbrID JOIN communication c USING(CommID)
                    LEFT JOIN communication_channel ch ON ch.ChannelID=COALESCE(x.ChannelID,c.ChannelID)";
                break;
        }
        return $this->rows("SELECT $fields FROM $table x $join WHERE $where ORDER BY $order",$args);
    }

    public function timeline(int $id): array
    {
        $this->one("SELECT 1 FROM visitor WHERE VisitorID=? AND NOT EXISTS
            (SELECT 1 FROM operational_archive WHERE ModuleName='visitors' AND RecordID=?)",[$id,$id]);
        return $this->rows("SELECT VisitDate day,'Visit' kind,v.Notes,e.EventName detail
            FROM visitor_visit v LEFT JOIN church_event e USING(EventID) WHERE VisitorID=?
            UNION ALL SELECT FollowUpDate,FollowUpType,Notes,CONCAT('Next · ',NextFollowUpDate)
            FROM visitor_followup WHERE VisitorID=? ORDER BY day DESC",[$id,$id]);
    }

    public function rowsForAttendance(): array
    {
        return $this->rows("SELECT EventID id,CONCAT(EventName,' · ',DATE(EventDateTime)) label FROM church_event
            WHERE Deleted=0 AND EventDateTime<=NOW() ORDER BY EventDateTime DESC,EventID");
    }

    private function register(int $event): array
    {
        if (!$event) return [];
        $this->one('SELECT 1 FROM church_event WHERE EventID=? AND Deleted=0',[$event]);
        return $this->rows("SELECT m.MbrID,m.MbrUniqueID,CONCAT_WS(' ',m.MbrFirstName,m.MbrFamilyName) MemberName,
            b.BranchName,a.Status,a.CheckInTime FROM churchmember m JOIN branch b USING(BranchID)
            LEFT JOIN event_attendance a ON a.MbrID=m.MbrID AND a.EventID=?
            WHERE m.Deleted=0 ORDER BY m.MbrFamilyName,m.MbrFirstName,m.MbrID",[$event]);
    }

    public function attendance(int $event,array $marks): int
    {
        $this->one('SELECT 1 FROM church_event WHERE EventID=? AND Deleted=0 AND EventDateTime<=NOW() FOR UPDATE',[$event]);
        if (!$marks || count($marks)>500) throw new DomainException('Select between one and 500 members.');
        $seen=[];
        foreach ($marks as $mark) {
            $member=filter_var($mark['member_id'] ?? null,FILTER_VALIDATE_INT);
            if (!$member || isset($seen[$member]) || !in_array($mark['status'] ?? '',['Present','Late','Absent'],true))
                throw new DomainException('Select one attendance status per member.');
            $seen[$member]=true;
            $this->one('SELECT 1 FROM churchmember WHERE MbrID=? AND Deleted=0',[$member]);
        }
        $repo=new EventRepository();
        foreach ($marks as $mark) {
            $repo->recordAttendance(['EventID'=>$event,'MbrID'=>(int)$mark['member_id'],'Status'=>$mark['status']]);
        }
        $this->log('attendance.record','event',$event,['count'=>count($marks)]);
        return $event;
    }

    private function insert(string $table,array $values): int
    {
        $columns=implode(',',array_keys($values));
        $slots=implode(',',array_fill(0,count($values),'?'));
        $this->rows("INSERT INTO $table ($columns) VALUES ($slots)",array_values($values));
        return (int)$this->db->lastInsertId();
    }

    private function visitorAction(string $action,array $old,array $data): int
    {
        $id=(int)$old['VisitorID'];
        if ($old['ConvertedToMemberID']) throw new DomainException('Already converted.');
        $values=$this->validate($action,$data);
        if ($action==='convert') {
            $member=$values['ConvertedToMemberID'];
            if (!$member) {
                if (!$values['MbrGender'] || !$values['MshipTypeID']) throw new DomainException('Choose an existing member or complete the new member fields.');
                if ($this->rows('SELECT 1 FROM churchmember m LEFT JOIN member_phone p USING(MbrID)
                    WHERE m.Deleted=0 AND (m.MbrEmailAddress=? OR p.PhoneNumber=? OR
                    (m.MbrFirstName=? AND m.MbrFamilyName=? AND m.BranchID=?)) FOR UPDATE',
                    [$old['EmailAddress'],$old['PhoneNumber'],$old['FirstName'],$old['LastName'],$old['BranchID']]))
                    throw new DomainException('A possible match exists. Review the directory before linking a member.');
                $status=$this->one("SELECT StatusID FROM membership_status WHERE StatusName='Active' AND IsActive=1")['StatusID'];
                $member=$this->insert('churchmember',[
                    'MbrUniqueID'=>'MBR'.date('my').'-V'.$id,'MbrFirstName'=>$old['FirstName'],'MbrFamilyName'=>$old['LastName'],
                    'MbrEmailAddress'=>$old['EmailAddress'],'MbrGender'=>$values['MbrGender'],'MbrRegistrationDate'=>date('Y-m-d'),
                    'MbrMembershipStatusID'=>$status,'BranchID'=>$old['BranchID']]);
                if ($old['PhoneNumber']) $this->insert('member_phone',['MbrID'=>$member,'PhoneNumber'=>$old['PhoneNumber'],'IsPrimary'=>1]);
                $this->insert('member_membership_type',['MbrID'=>$member,'MshipTypeID'=>$values['MshipTypeID'],'StartDate'=>date('Y-m-d')]);
                $this->log('member.create','member',$member,['visitor'=>$id]);
            }
            $this->one('SELECT 1 FROM churchmember WHERE MbrID=? AND BranchID=? AND Deleted=0 FOR UPDATE',[$member,$old['BranchID']]);
            if ($this->rows('SELECT 1 FROM visitor WHERE ConvertedToMemberID=? FOR UPDATE',[$member]))
                throw new DomainException('That member already has a linked visitor.');
            $this->rows('UPDATE visitor SET ConvertedToMemberID=?,ConvertedAt=NOW() WHERE VisitorID=?',[$member,$id]);
            return $id;
        }
        $date=$values['VisitDate'] ?? $values['FollowUpDate'];
        if ($date<$old['FirstVisitDate'] || $date>date('Y-m-d')) throw new DomainException('Choose a date between the first visit and today.');
        if ($action==='visit') {
            if ($values['EventID']) $this->one('SELECT 1 FROM church_event WHERE EventID=? AND DATE(EventDateTime)=? AND (BranchID=? OR BranchID IS NULL)',[$values['EventID'],$date,$old['BranchID']]);
            if ($this->rows('SELECT 1 FROM visitor_visit WHERE VisitorID=? AND VisitDate=? AND EventID <=> ?',[$id,$date,$values['EventID']]))
                throw new DomainException('Visit already recorded.');
            $this->insert('visitor_visit',$values+['VisitorID'=>$id,'RecordedBy'=>$this->member]);
            $this->rows('UPDATE visitor SET LastVisitDate=GREATEST(COALESCE(LastVisitDate,FirstVisitDate),?),VisitCount=VisitCount+1 WHERE VisitorID=?',[$date,$id]);
        } else {
            if ($values['NextFollowUpDate'] && $values['NextFollowUpDate']<=$date) throw new DomainException('Next follow-up must be later.');
            $this->insert('visitor_followup',$values+['VisitorID'=>$id,'PerformedBy'=>$this->member]);
        }
        return $id;
    }

    private function dispatch(array $draft,bool $live): int
    {
        if ($live && ($_ENV['OPERATIONS_LIVE_DELIVERY'] ?? '')!=='true') throw new DomainException('Live delivery is disabled.');
        $statusName=$live?'Pending':'Simulated';
        $id=(int)$draft['CommID'];
        $this->one('SELECT 1 FROM communication_channel WHERE ChannelID=? AND IsActive=1',[$draft['ChannelID']]);
        [$where,$params]=match ($draft['TargetType']) {
            'Member'=>['m.MbrID=?',[$draft['TargetMemberID']]],
            'Branch'=>['m.BranchID=?',[$draft['TargetBranchID']]],
            'Group'=>['EXISTS (SELECT 1 FROM group_member gm JOIN church_group g USING(GroupID)
                WHERE gm.MbrID=m.MbrID AND gm.GroupID=? AND gm.IsActive=1 AND gm.LeftAt IS NULL AND g.IsActive=1 AND g.Deleted=0)',[$draft['TargetGroupID']]],
            'All'=>['1=1',[]],
            default=>throw new DomainException('Unsupported audience.')
        };
        $this->rows("INSERT INTO communication_delivery (CommID,MbrID,ChannelID,Status)
            SELECT ?,m.MbrID,?,? FROM churchmember m JOIN membership_status s ON s.StatusID=m.MbrMembershipStatusID
            JOIN branch b ON b.BranchID=m.BranchID WHERE m.Deleted=0 AND s.StatusName='Active' AND b.IsActive=1 AND $where",
            [$id,$draft['ChannelID'],$statusName,...$params]);
        $count=$this->one('SELECT COUNT(*) n FROM communication_delivery WHERE CommID=?',[$id])['n'];
        if (!$count) throw new DomainException('No eligible active recipients.');
        $status=$this->one("SELECT StatusID FROM communication_status WHERE StatusName=?",[$statusName])['StatusID'];
        $this->rows('UPDATE communication SET StatusID=?,TotalRecipients=? WHERE CommID=?',[$status,$count,$id]);
        return $id;
    }

    public function download(int $id,bool $administrator): array
    {
        return $this->one("SELECT f.OriginalName,f.Content FROM document x JOIN document_content f USING(DocumentID)
            WHERE x.DocumentID=? AND NOT EXISTS(SELECT 1 FROM operational_archive WHERE ModuleName='documents' AND RecordID=x.DocumentID)
            AND ".$this->visible($administrator),[$id]);
    }

    private function file(array $upload): array
    {
        $name=$upload['name'] ?? '';
        $content=$upload['content'] ?? '';
        if (!$content || strlen($content)>5*1024*1024 || !preg_match('/^[\pL\pN _().-]{1,190}\.(pdf|png|jpg|jpeg|txt)$/iuD',$name))
            throw new DomainException('Choose a PDF, PNG, JPEG or text file up to 5 MB with a simple file name.');
        $type=(new \finfo(FILEINFO_MIME_TYPE))->buffer($content);
        $allowed=['application/pdf'=>['pdf'],'image/png'=>['png'],'image/jpeg'=>['jpg','jpeg'],'text/plain'=>['txt']];
        if (!in_array(strtolower(pathinfo($name,PATHINFO_EXTENSION)),$allowed[$type] ?? [],true))
            throw new DomainException('File contents and extension do not match.');
        return ['OriginalName'=>$name,'Content'=>$content,'FileType'=>$type];
    }

    public function change(string $module,string $action,int $id,array $data,bool $administrator=false,array $upload=[]): int
    {
        if (!isset(self::MODULES[$module][3][$action]) || $action==='download' || ($action==='create' ? $id!==0 : $id<1))
            throw new DomainException('Invalid operation.');
        [$table,$key]=self::MODULES[$module];
        if ($module==='attendance') {
            if (!is_array($data['marks'] ?? null)) throw new DomainException('Select attendance marks.');
            return $this->attendance($id,$data['marks']);
        }
        $old=$id?$this->one("SELECT * FROM $table WHERE $key=? AND NOT EXISTS
            (SELECT 1 FROM operational_archive WHERE ModuleName=? AND RecordID=?) FOR UPDATE",[$id,$module,$id]):[];
        if ($module==='documents' && $id && !$administrator && $old['UploadedBy']!=$this->member)
            throw new DomainException('Only the uploader or a document administrator can change this file.');
        if ($module==='messages' && $id) {
            $this->one("SELECT 1 FROM communication_status WHERE StatusID=? AND StatusName='Draft'",[$old['StatusID']]);
            if ($this->rows('SELECT 1 FROM communication_delivery WHERE CommID=?',[$id])) throw new DomainException('Already processed.');
        }
        if ($action==='archive') {
            if ($module==='milestones') $this->rows('UPDATE member_milestone SET Deleted=1 WHERE MilestoneID=?',[$id]);
            $this->insert('operational_archive',['ModuleName'=>$module,'RecordID'=>$id]);
        } elseif ($action==='end') {
            $this->rows('UPDATE member_volunteer_role SET IsActive=0,EndDate=GREATEST(StartDate,CURDATE()) WHERE MemberVolunteerRoleID=?',[$id]);
        } elseif ($action==='simulate' || $action==='send') {
            $this->dispatch($old,$action==='send');
        } elseif (in_array($action,['visit','follow','convert'],true)) {
            $this->visitorAction($action,$old,$data);
        } else {
            $values=$this->validate($module,$data);
            $today=date('Y-m-d');
            foreach (['FirstVisitDate','AcquisitionDate','MaintenanceDate','MilestoneDate'] as $date) {
                if (isset($values[$date]) && $values[$date]>$today) throw new DomainException('Choose a date up to today.');
            }
            switch ($module) {
                case 'visitors':
                    if (!$id) $values['LastVisitDate']=$values['FirstVisitDate'];
                    elseif ($old['ConvertedToMemberID'] || $old['FirstVisitDate']!==$values['FirstVisitDate'] || $old['BranchID']!=$values['BranchID'])
                        throw new DomainException('Conversion, first visit and original branch are locked.');
                    if ($values['AssignedFollowUpPerson']) $this->one('SELECT 1 FROM churchmember WHERE MbrID=? AND BranchID=?',[$values['AssignedFollowUpPerson'],$values['BranchID']]);
                    break;
                case 'milestones':
                    if ($id && $old['Deleted']) throw new DomainException('Archived milestone.');
                    if (!$id) $values['RecordedBy']=$this->member;
                    break;
                case 'volunteers':
                    if ($id && !$old['IsActive']) throw new DomainException('Qualification has ended.');
                    if ($values['EndDate'] && $values['EndDate']<$values['StartDate']) throw new DomainException('End date precedes start date.');
                    $this->one('SELECT 1 FROM churchmember WHERE MbrID=? FOR UPDATE',[$values['MbrID']]);
                    if ($this->rows("SELECT 1 FROM member_volunteer_role WHERE IsActive=1 AND MbrID=? AND VolunteerRoleID=?
                        AND MemberVolunteerRoleID<>? AND StartDate<=COALESCE(?,'9999-12-31') AND COALESCE(EndDate,'9999-12-31')>=?",
                        [$values['MbrID'],$values['VolunteerRoleID'],$id,$values['EndDate'],$values['StartDate']]))
                        throw new DomainException('Overlapping volunteer qualification.');
                    if (!$id) $values['AssignedBy']=$this->member;
                    break;
                case 'assignments':
                    $event=(int)($old['EventID'] ?? $data['EventID'] ?? 0);
                    $day=$this->one('SELECT DATE(EventDateTime) day FROM church_event WHERE EventID=? AND Deleted=0 FOR UPDATE',[$event])['day'];
                    if ($values['Status']!=='Cancelled') {
                        $this->one('SELECT 1 FROM member_volunteer_role WHERE MbrID=? AND VolunteerRoleID=? AND IsActive=1
                            AND StartDate<=? AND (EndDate IS NULL OR EndDate>=?)',[$values['MbrID'],$values['VolunteerRoleID'],$day,$day]);
                        if ($this->rows("SELECT 1 FROM event_volunteer WHERE EventID=? AND MbrID=? AND VolunteerRoleID=? AND AssignmentID<>? AND Status<>'Cancelled'",
                            [$event,$values['MbrID'],$values['VolunteerRoleID'],$id])) throw new DomainException('Already assigned.');
                    }
                    if (!$id) $values+=['AssignedBy'=>$this->member,'EventID'=>$event];
                    break;
                case 'maintenance':
                    if ($values['NextMaintenanceDate'] && $values['NextMaintenanceDate']<=$values['MaintenanceDate'])
                        throw new DomainException('Next service must be later.');
                    $this->one('SELECT 1 FROM asset WHERE AssetID=? AND AcquisitionDate<=? FOR UPDATE',[$values['AssetID'],$values['MaintenanceDate']]);
                    if (!$id) $values['RecordedBy']=$this->member;
                    break;
                case 'assets':
                    if ($id && $this->rows('SELECT 1 FROM asset_maintenance WHERE AssetID=? AND MaintenanceDate<?',[$id,$values['AcquisitionDate']]))
                        throw new DomainException('Acquisition must precede maintenance.');
                    if ($values['SerialNumber'] && $this->rows('SELECT 1 FROM asset WHERE SerialNumber=? AND AssetID<>?',[$values['SerialNumber'],$id]))
                        throw new DomainException('Serial number already registered.');
                    break;
                case 'sermons':
                    if (!$id) $values['UploadedBy']=$this->member;
                    break;
                case 'templates':
                    if (!$id) $values['CreatedBy']=$this->member;
                    break;
                case 'messages':
                    foreach (['Member','Branch','Group'] as $target) {
                        $column='Target'.$target.'ID';
                        if ($target!==$values['TargetType']) $values[$column]=null;
                        elseif (!$values[$column]) throw new DomainException('Select a recipient.');
                    }
                    if (!$id) $values+=['SentBy'=>$this->member,'StatusID'=>$this->one("SELECT StatusID FROM communication_status WHERE StatusName='Draft'")['StatusID']];
                    break;
                case 'documents':
                    $visibility=$values['Visibility'];
                    unset($values['Visibility']);
                    if (!$id) {
                        $file=$this->file($upload);
                        $values+=['BranchID'=>$this->home(),'UploadedBy'=>$this->member,'FileURL'=>'protected:'.bin2hex(random_bytes(16)),
                            'FileType'=>$file['FileType'],'FileSize'=>strlen($file['Content'])];
                    } else {
                        $this->one('SELECT 1 FROM document_content WHERE DocumentID=?',[$id]);
                        $this->rows('UPDATE document_content SET Visibility=? WHERE DocumentID=?',[$visibility,$id]);
                    }
                    break;
            }
            if (!$id && in_array($module,['messages','templates','sermons'],true))
                $values['OwnerBranchID']=$this->home();
            if ($id) {
                $set=implode(',',array_map(fn($col)=>"$col=?",array_keys($values)));
                $this->rows("UPDATE $table SET $set WHERE $key=?",[...array_values($values),$id]);
            } else {
                $id=$this->insert($table,$values);
                if ($module==='documents') $this->insert('document_content',['DocumentID'=>$id,'Visibility'=>$visibility,
                    'OriginalName'=>$file['OriginalName'],'Content'=>$file['Content']]);
                if ($module==='visitors') $this->insert('visitor_visit',['VisitorID'=>$id,'VisitDate'=>$values['FirstVisitDate'],'RecordedBy'=>$this->member]);
            }
        }
        $this->log($module.'.'.$action,$table,$id);
        return $id;
    }
}
