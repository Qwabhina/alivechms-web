<?php
declare(strict_types=1);

// CLI only. Pipe the development admin password on stdin. No credentials in source.
if (PHP_SAPI !== 'cli') {
    http_response_code(404);
    exit;
}
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
Dotenv\Dotenv::createImmutable($root)->load();
if ($_ENV['APP_ENV'] !== 'development' || !in_array($_ENV['DB_HOST'], ['localhost','127.0.0.1'], true)
    || !in_array($_ENV['DB_NAME'], ['alivechms','alive_chms','alivechms_test'], true)) {
    throw new RuntimeException('Local OneChurch development databases only.');
}
$db = new PDO('mysql:host='.$_ENV['DB_HOST'].';port='.(int)($_ENV['DB_PORT'] ?? 3306).';dbname='.$_ENV['DB_NAME'].';charset=utf8mb4',
    $_ENV['DB_USER'], $_ENV['DB_PASS'], [PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
$db->exec("SET SESSION sql_mode='STRICT_TRANS_TABLES,NO_ENGINE_SUBSTITUTION'");
if (!$db->query("SELECT GET_LOCK('onechurch_demo_seed', 3)")->fetchColumn()) {
    throw new RuntimeException('Another seed is running.');
}
$marker = 'demo.seed.v1';
if ($db->query("SELECT 1 FROM migration WHERE MigrationName='demo.seed.v1'")->fetchColumn()) {
    exit("Already seeded. No changes.\n");
}
foreach ($db->query("SELECT TABLE_NAME, ENGINE FROM information_schema.tables WHERE TABLE_SCHEMA=DATABASE() AND TABLE_TYPE='BASE TABLE'")->fetchAll() as $t) {
    $name = $t['TABLE_NAME'];
    if (!preg_match('/^\w+$/D', $name) || $t['ENGINE'] !== 'InnoDB' ||
        $db->query("SELECT 1 FROM $name LIMIT 1")->fetchColumn()) {
        throw new RuntimeException("Expected an empty InnoDB database. Check $name.");
    }
}
$password = rtrim((string)fgets(STDIN), "\r\n");
if (strlen($password)<10) throw new RuntimeException('Supply the admin password on stdin (10+ characters).');
$hash = password_hash($password, PASSWORD_DEFAULT);
unset($password);
$today = new DateTimeImmutable('today', new DateTimeZone('Africa/Accra'));
$year = (int)$today->format('Y');
$date = fn(int $days) => $today->modify("$days days")->format('Y-m-d');
$statements = [];
$add = function(string $table, string $columns, ...$values) use ($db,&$statements) {
    $slots = implode(',', array_fill(0,count($values),'?'));
    $sql = "INSERT INTO $table ($columns) VALUES ($slots)";
    $statements[$sql] ??= $db->prepare($sql);
    $statements[$sql]->execute($values);
};
require $root.'/migrations/operational_storage.php';
$db->beginTransaction();
try {
    foreach ([
        'membership_status StatusID StatusName'=>'Active|Inactive|Transferred|Deceased',
        'membership_type MshipTypeID MshipTypeName'=>'Full|Associate|Regular Attender',
        'phone_type TypeID TypeName'=>'Mobile|Home|Work',
        'marital_status StatusID StatusName'=>'Married|Single|Widowed|Divorced',
        'education_level LevelID LevelName'=>'Secondary|Diploma|Bachelor|Postgraduate',
        'family_relationship RelationshipID RelationshipName'=>'Head|Spouse|Child|Sibling',
        'milestone_type MilestoneTypeID TypeName'=>'Baptism|Confirmation|Marriage|Dedication',
        'group_type GroupTypeID GroupTypeName'=>'Ministry|Fellowship|Small Group',
        'volunteer_role VolunteerRoleID RoleName'=>'Usher|Musician|Coordinator',
        'expense_category ExpCategoryID CategoryName'=>'Utilities|Outreach|Maintenance|Transport',
        'contribution_type ContributionTypeID ContributionTypeName'=>'Tithe|Offering|Building Fund|Missions',
        'pledge_type PledgeTypeID PledgeTypeName'=>'Building Fund|Outreach',
        'document_category CategoryID CategoryName'=>'Minutes|Policies|Reports',
        'asset_condition ConditionID ConditionName'=>'Good|Fair|Needs Repair',
        'asset_status StatusID StatusName'=>'In Use|In Storage|Retired',
        'communication_channel ChannelID ChannelName'=>'Email|SMS|In-App',
        'communication_status StatusID StatusName'=>'Draft|Pending|Sent|Failed',
    ] as $key=>$names) {
        [$table,$id,$field] = explode(' ',$key);
        foreach (explode('|',$names) as $i=>$name) $add($table,"$id,$field",$i+1,$name);
    }
    foreach (['Cash','Mobile Money','Bank Transfer','Cheque'] as $i=>$name)
        $add('payment_method','PaymentMethodID,PaymentMethodName,DisplayOrder',$i+1,$name,$i+1);
    foreach (['Adenta Central','Tema Community Chapel'] as $i=>$name) {
        $b=$i+1;
        $add('branch','BranchID,BranchName,BranchCode,BranchAddress,TimeZone',$b,$name,$i?'TEM':'ADC',$i?'Community 8, Tema':'Adenta, Accra','Africa/Accra');
        foreach ([$year,$year-1] as $k=>$y)
            $add('fiscal_year','FiscalYearID,FiscalYearName,StartDate,EndDate,BranchID,Status',$b+2*$k,"$name $y","$y-01-01","$y-12-31",$b,$k?'Closed':'Active');
    }
    $surnames=explode(' ','Mensah Boateng Owusu Asare Ofori Quaye Addo Tetteh Amankwah Adjei Osei Arthur Badu Appiah Sarpong Lamptey Aidoo Ansah Dapaah Agyei Nortey Antwi Essel Kusi');
    $women=explode(' ','Ama Abena Akosua Adwoa Yaa Esi Afia Akua Efua Adwoa Dede Selina');
    $men=explode(' ','Kwame Kofi Kojo Kwesi Yaw Kwabena Nii Daniel Emmanuel Isaac Joseph Samuel');
    foreach ($surnames as $i=>$surname) {
        $b=$i<16?1:2;
        $f=$i+1;
        $add('family','FamilyID,FamilyName,BranchID,FamilyAddress',$f,"$surname Family",$b,($f+10).' Cedar Lane, '.($b===1?'Adenta':'Tema'));
        foreach ([0,1] as $j) {
            $m=2*$i+$j+1;
            $first=$j?$women[($i*5)%12]:$men[$i%12];
            $joined=$date(-760+13*$i+$j);
            $email="member$m@example.invalid";
            $uid='MBR'.date('my',strtotime($joined)).'-'.sprintf('%04d',$m);
            $add('churchmember','MbrID,MbrUniqueID,MbrFirstName,MbrFamilyName,MbrGender,MbrEmailAddress,MbrDateOfBirth,MbrOccupation,MbrMaritalStatusID,MbrEducationLevelID,MbrRegistrationDate,MbrMembershipStatusID,BranchID,FamilyID',
                $m,$uid,$first,$surname,$j?'Female':'Male',$email,sprintf('%04d-%02d-%02d',$year-30-$i+$j,1+$m%12,1+$m%27),
                ['Teacher','Accountant','Nurse','Engineer','Designer','Trader','Architect'][$m%7],1,1+$m%4,$joined,$m%15===0?2:1,$b,$f);
            $add('family_member','FamilyID,MbrID,RelationshipID',$f,$m,$j+1);
            $add('member_phone','MbrID,PhoneNumber,PhoneTypeID,IsPrimary',$m,sprintf('000000%04d',$m),1,1);
            $add('member_membership_type','MbrID,MshipTypeID,StartDate',$m,1+($m%6===0),$joined);
            if (!$j) $add('member_milestone','MbrID,MilestoneTypeID,MilestoneDate,Location,RecordedBy',$m,1,$date(-300+$i),'Main sanctuary',1);
        }
        $db->prepare('UPDATE family SET HeadOfHouseholdID=? WHERE FamilyID=?')->execute([$m-1,$f]);
    }
    $add('user_authentication','UserID,MbrID,Username,Email,PasswordHash,EmailVerified,IsActive,MustChangePassword',1,1,'admin','admin@example.invalid',$hash,1,1,0);
    foreach (['Administrator','Treasurer','Membership Secretary','Pastor'] as $i=>$role)
        $add('church_role','RoleID,RoleName,IsSystemRole,DisplayOrder',$i+1,$role,$i===0?1:0,$i+1);
    $add('member_role','MbrID,RoleID,StartDate',1,1,$date(-365));
    // Keep legacy grants even when no current route references them.
    $perms=array_fill_keys(['groups.create','groups.edit','expenses.edit'], true);
    foreach (array_merge(glob($root.'/routes/*.php'),[$root.'/frontend/src/router/index.ts']) as $file) {
        preg_match_all("~(?:authorize\(\s*|permission:\s*)['\"]([\w-]+(?:\.[\w-]+)*)['\"]~",file_get_contents($file),$matches);
        foreach ($matches[1] as $p) $perms[$p]=true;
    }
    $perms += \AliveChMS\Core\Identity\PermissionCatalog::SETTINGS + \AliveChMS\Core\Identity\PermissionCatalog::FINANCE + \AliveChMS\Core\Identity\PermissionCatalog::ANALYTICS + \AliveChMS\Core\Identity\PermissionCatalog::OPERATIONS;
    $perms += array_fill_keys(\AliveChMS\Core\Identity\PermissionCatalog::actions(),true);
    ksort($perms);
    $categories=[];
    foreach (array_keys($perms) as $i=>$p) {
        $category=\AliveChMS\Core\Identity\PermissionCatalog::group($p) ?? ucfirst(explode('.',$p)[0]);
        if (!isset($categories[$category])) {
            $categories[$category]=count($categories)+1;
            $add('permission_category','CategoryID,CategoryName',$categories[$category],ucfirst($category));
        }
        $add('permission','PermissionID,PermissionName,CategoryID,PermissionDescription',$i+1,$p,$categories[$category],\AliveChMS\Core\Identity\PermissionCatalog::description($p));
        $add('role_permission','RoleID,PermissionID',1,$i+1);
    }
    $add('communication_status','StatusID,StatusName',5,'Simulated');
    foreach (['Utilities','Outreach','Maintenance','Transport'] as $i=>$name)
        $add('budget_item_category','SubcategoryID,CategoryType,SubcategoryName',$i+1,'Expense',$name);
    foreach ([1,2] as $b) {
        $start=$b===1?1:33;
        $place=$b===1?'Adenta':'Tema';
        foreach (['Sanctuary Choir','Care Fellowship','Bible Study'] as $i=>$name) {
            $g=3*($b-1)+$i+1;
            $add('church_group','GroupID,GroupName,GroupLeaderID,GroupTypeID,BranchID,MeetingSchedule',$g,"$place $name",$start+$i,$i+1,$b,'Saturday 16:00');
            for ($n=0;$n<8;$n++) $add('group_member','GroupID,MbrID,JoinedAt',$g,$start+$i+$n,$date(-150));
        }
        foreach ([-21,-7,4,14] as $i=>$offset) {
            $e=4*($b-1)+$i+1;
            $day=$date($offset);
            $title=['Thanksgiving Service','Prayer Meeting','Community Outreach','Choir Workshop'][$i];
            $add('church_event','EventID,EventName,EventDateTime,EndDateTime,Location,BranchID,CreatedBy',$e,"$place $title","$day 09:00:00","$day 11:00:00","$place Hall",$b,1);
            if ($offset<0) for ($n=0;$n<10;$n++)
                $add('event_attendance','EventID,MbrID,CheckInTime,AttendedBy',$e,$start+$n,"$day 08:5$n:00",1);
            $add('member_volunteer_role','MbrID,VolunteerRoleID,StartDate',$start+$i,1,$date(-120));
            $add('event_volunteer','EventID,MbrID,VolunteerRoleID,AssignedBy',$e,$start+$i,1,1);
        }
        for ($i=0;$i<6;$i++) {
            $v=($b-1)*6+$i+1;
            $add('visitor','VisitorID,FirstName,LastName,EmailAddress,FirstVisitDate,LastVisitDate,VisitCount,Source,BranchID,AssignedFollowUpPerson',
                $v,$women[$v-1],$surnames[23-$i],"guest$v@example.invalid",$date(-21),$date(-21),1,'Invitation',$b,$start);
            $add('visitor_visit','VisitorID,VisitDate,EventID,RecordedBy',$v,$date(-21),4*$b-3,1);
            if ($i<3) $add('visitor_followup','VisitorID,FollowUpDate,FollowUpType,Notes,PerformedBy',$v,$date(-18),'Phone','Welcomed and shared the service schedule.',$start);
        }
        $add('church_budget','BudgetID,BudgetTitle,TotalAmount,BudgetStatus,FiscalYearID,BranchID,CreatedBy',$b,"$place operating budget $year",24000,'Approved',$b,$b,2);
        $add('budget_approval','BudgetID,ApprovedBy,ApprovalStatus,ApprovedAt',$b,1,'Approved',"$year-01-01");
        foreach (['Utilities','Outreach','Maintenance','Transport'] as $i=>$name)
            $add('budget_item','BudgetID,ItemName,Amount,CategoryType,SubcategoryID',$b,$name,[6000,9000,5000,4000][$i],'Expense',$i+1);
        $add('pledge_campaign','CampaignID,CampaignName,StartDate,EndDate,TargetAmount,BranchID,CreatedBy',$b,"$place Hall Renovation","$year-01-01","$year-12-31",50000,$b,1);
        $span=(int)$today->format('z');
        for ($n=0;$n<60;$n++) {
            $id=60*($b-1)+$n+1;
            $day=$date(-min($span,$n*4));
            $m=$start+$n%14;
            $amount=[50,120,85,200,75,350,100][$n%7];
            $add('contribution','ContributionID,MbrID,ContributionAmount,ContributionDate,ContributionTypeID,PaymentMethodID,PaymentReference,ReceiptNumber,FiscalYearID,BranchID,RecordedBy',
                $id,$m,$amount,$day,$n<4?3:1+$n%4,1+$n%3,"DEMO-C$id","RC-$year-$id",$b,$b,1);
            if ($n<4) {
                $add('pledge','PledgeID,MbrID,CampaignID,PledgeTypeID,PledgeAmount,PledgeDate,DueDate,Status,FiscalYearID,CreatedBy',
                    $id,$m,$b,1,500,"$year-01-01","$year-12-31",'Active',$b,1);
                $add('pledge_payment','PledgeID,ContributionID,PaymentAmount,PaymentDate,RecordedBy',$id,$id,$amount,$day,1);
            }
        }
        for ($n=0;$n<16;$n++) {
            $id=16*($b-1)+$n+1;
            $title=['Electricity bill','Food parcels','Hall repairs','Bus hire'][$n%4];
            $status=$n===0?'Rejected':($n<4?'Pending':'Approved');
            $day=$date(-min($span,$n*12));
            $add('expense','ExpID,ExpTitle,ExpDescription,ExpAmount,ExpDate,ExpCategoryID,PaymentMethodID,ApprovalStatus,FiscalYearID,BranchID,RequestedBy,RequestedAt',
                $id,$title,"$place - $title",125+$n*15,$day,1+$n%4,1,$status,$b,$b,$start+1,$day);
            if ($status!=='Pending') $add('expense_approval','ExpID,ApproverID,ApprovalStatus,ApprovedAt',$id,1,$status,$day);
        }
        $add('asset','AssetName,AssetConditionID,AssetStatusID,AcquisitionDate,AcquisitionValue,Location,BranchID',"$place digital piano",1,1,$date(-300),8500,"$place Hall",$b);
    }
    foreach ([
        'General'=>['church_name'=>'OneChurch Demo','church_motto'=>'Faith, Hope, and Love',
            'church_email'=>'office@example.invalid','church_address'=>'Adenta, Accra, Ghana'],
        'Regional'=>['currency_symbol'=>'GH₵','currency_code'=>'GHS','date_format'=>'Y-m-d','timezone'=>'Africa/Accra'],
    ] as $category=>$settings) {
        foreach ($settings as $key=>$value)
            $add('system_setting','SettingKey,SettingValue,SettingType,Category',$key,$value,'string',$category);
    }
    $add('migration','MigrationName,Batch',$marker,1);
    $query=$db->query('CALL sp_get_user_permissions(1)');
    $count=count($query->fetchAll());
    $query->closeCursor();
    if ($count!==count($perms) || $count<10) throw new RuntimeException('RBAC check failed.');
    if (($argv[1]??'')==='--commit') {
        $db->commit();
        require $root.'/migrations/branch_access.php';
        echo "Committed";
    } else {
        $db->rollBack();
        echo "Rehearsed and rolled back";
    }
    echo " 48 members, 2 branches, $count admin permissions.\n";
} catch (Throwable $e) {
    if ($db->inTransaction()) $db->rollBack();
    throw $e;
}
