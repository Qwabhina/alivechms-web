<?php
declare(strict_types=1);

namespace AliveChMS\Core\System;

use AliveChMS\Core\Identity\Administration;
use DateTimeImmutable;
use DateTimeZone;
use DomainException;

final class SettingsManagement extends Administration
{
    public function branches(): array
    {
        return $this->rows("SELECT b.*, (SELECT COUNT(*) FROM churchmember m
            WHERE m.BranchID=b.BranchID AND m.Deleted=0) MemberCount FROM branch b ORDER BY b.BranchName");
    }

    private function branch(int $id): array
    {
        return $this->rows('SELECT * FROM branch WHERE BranchID=? FOR UPDATE',[$id])[0]
            ?? throw new DomainException('Branch not found.');
    }

    public function saveBranch(int $id, array $input): int
    {
        $old = $id ? $this->branch($id) : [];
        $fields = ['branch_name'=>'BranchName','branch_code'=>'BranchCode','branch_address'=>'BranchAddress',
            'branch_email'=>'BranchEmailAddress','branch_phone'=>'BranchPhoneNumber','time_zone'=>'TimeZone'];
        $values = [];
        foreach ($fields as $key=>$column) {
            $v = trim($input[$key] ?? $old[$column] ?? '');
            $values[$column] = $v === '' ? null : $v;
        }
        $name = $values['BranchName'];
        $code = $values['BranchCode'];
        $zone = $values['TimeZone'] ?? 'UTC';
        if (!$name || mb_strlen($name)>200 || mb_strlen($code ?? '')>20 ||
            mb_strlen($values['BranchPhoneNumber'] ?? '')>20 || strlen($values['BranchAddress'] ?? '')>65535) {
            throw new DomainException('Check branch name, code, phone and address lengths.');
        }
        $email = $values['BranchEmailAddress'];
        if ($email && (strlen($email)>150 || !filter_var($email,FILTER_VALIDATE_EMAIL))) throw new DomainException('Enter a valid email address.');
        if (!in_array($zone,DateTimeZone::listIdentifiers(),true)) throw new DomainException('Select a valid time zone.');
        $values['TimeZone'] = $zone;
        if ($this->rows('SELECT 1 FROM branch WHERE (BranchName=? OR BranchCode=?) AND BranchID<>? FOR UPDATE',[$name,$code,$id])) {
            throw new DomainException('Branch name or code is already in use.');
        }
        $action = $id ? 'BRANCH_UPDATED' : 'BRANCH_CREATED';
        $id = $this->persist('branch','BranchID',$id,$values);
        $this->log($action,'Branch',$id,['name'=>$name]);
        return $id;
    }

    public function setBranchActive(int $id, bool $active): void
    {
        $row = $this->branch($id);
        if ((bool)$row['IsActive'] === $active) throw new DomainException('Branch status has already changed.');
        if (!$active && ($this->rows('SELECT 1 FROM churchmember WHERE BranchID=? AND Deleted=0 LIMIT 1',[$id])
            || $this->rows("SELECT 1 FROM fiscal_year WHERE BranchID=? AND Status IN ('Active','Draft') LIMIT 1",[$id])
            || !$this->rows('SELECT BranchID FROM branch WHERE BranchID<>? AND IsActive=1 FOR UPDATE',[$id]))) {
            throw new DomainException('Keep at least one active branch. Reassign members and resolve active or draft fiscal years first.');
        }
        $this->rows('UPDATE branch SET IsActive=? WHERE BranchID=?',[(int)$active,$id]);
        $this->log($active?'BRANCH_RESTORED':'BRANCH_ARCHIVED','Branch',$id);
    }

    public function years(): array
    {
        return $this->rows('SELECT fy.*,b.BranchName FROM fiscal_year fy JOIN branch b USING(BranchID)
            ORDER BY fy.StartDate DESC,b.BranchName');
    }

    private function period(int $id): array
    {
        return $this->rows('SELECT * FROM fiscal_year WHERE FiscalYearID=? FOR UPDATE',[$id])[0]
            ?? throw new DomainException('Fiscal year not found.');
    }

    private function checkPeriod(int $branch, string $start, string $end, int $id, bool $activate): void
    {
        if (!$this->branch($branch)['IsActive']) throw new DomainException('Choose an active branch.');
        foreach ([$start,$end] as $date) {
            $parsed = DateTimeImmutable::createFromFormat('!Y-m-d',$date);
            if (!$parsed || $parsed->format('Y-m-d')!==$date || $date<'1000-01-01') throw new DomainException('Invalid period date.');
        }
        if ($start >= $end) throw new DomainException('End date must be after start date.');
        if ($this->rows("SELECT 1 FROM fiscal_year WHERE BranchID=? AND FiscalYearID<>? AND Status<>'Deleted'
            AND StartDate<=? AND EndDate>=? FOR UPDATE",[$branch,$id,$end,$start])) {
            throw new DomainException('This date range overlaps another fiscal year at the branch.');
        }
        if ($activate && $this->rows("SELECT 1 FROM fiscal_year WHERE BranchID=? AND Status='Active' FOR UPDATE",[$branch])) {
            throw new DomainException('Close the active fiscal year for this branch first.');
        }
    }

    public function saveYear(int $id, array $input, string $status='Draft'): int
    {
        $old = $id ? $this->period($id) : [];
        if ($id && ($old['Status']!=='Draft' || $status!=='Draft')) throw new DomainException('Only draft periods can be edited.');
        if (!in_array($status,['Draft','Active'],true)) throw new DomainException('Invalid initial status.');
        $start = $input['start_date'] ?? $old['StartDate'] ?? '';
        $end = $input['end_date'] ?? $old['EndDate'] ?? '';
        $branch = (int)($input['branch_id'] ?? $old['BranchID'] ?? 0);
        $name = trim($input['year_name'] ?? $input['name'] ?? $old['FiscalYearName'] ?? 'FY '.substr($start,0,4));
        if (!$name || mb_strlen($name)>100) throw new DomainException('Enter a fiscal year name of up to 100 characters.');
        $this->checkPeriod($branch,$start,$end,$id,$status==='Active');
        $action = $id ? 'FISCAL_YEAR_UPDATED' : 'FISCAL_YEAR_CREATED';
        $id = $this->persist('fiscal_year','FiscalYearID',$id,['FiscalYearName'=>$name,'BranchID'=>$branch,
            'StartDate'=>$start,'EndDate'=>$end,'Status'=>$status]);
        $this->log($action,'FiscalYear',$id,compact('name','branch','start','end','status'));
        return $id;
    }

    public function transition(int $id, string $action): void
    {
        $year = $this->period($id);
        $branch = (int)$year['BranchID'];
        if ($action==='close' && $year['Status']==='Active') {
            $this->rows("UPDATE fiscal_year SET Status='Closed' WHERE FiscalYearID=?",[$id]);
        } elseif ($action==='activate' && $year['Status']==='Draft') {
            $this->checkPeriod($branch,$year['StartDate'],$year['EndDate'],$id,true);
            $this->rows("UPDATE fiscal_year SET Status='Active' WHERE FiscalYearID=?",[$id]);
        } elseif ($action==='delete' && $year['Status']==='Draft') {
            $this->requireUnused('fiscal_year',$id);
            $this->rows('DELETE FROM fiscal_year WHERE FiscalYearID=?',[$id]);
        } else throw new DomainException('Invalid fiscal year transition.');
        $this->log('FISCAL_YEAR_'.['activate'=>'ACTIVATED','close'=>'CLOSED','delete'=>'DELETED'][$action],'FiscalYear',$id,compact('branch'));
    }

    /** Identifiers come exclusively from the internal catalog or database metadata. */
    private function persist(string $table,string $pk,int $id,array $values): int
    {
        $fields = implode('=?,',array_keys($values)).'=?';
        if ($id) {
            $this->rows("UPDATE $table SET $fields WHERE $pk=?",[...array_values($values),$id]);
            return $id;
        }
        $this->rows("INSERT INTO $table SET $fields",array_values($values));
        return (int)$this->db->lastInsertId();
    }

    private function requireUnused(string $table,int $id): void
    {
        $links = $this->rows('SELECT TABLE_NAME t,COLUMN_NAME c FROM information_schema.KEY_COLUMN_USAGE
            WHERE TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_SCHEMA=DATABASE() AND REFERENCED_TABLE_NAME=?',[$table]);
        foreach ($links as $link) {
            $t = $link['t'];
            $c = $link['c'];
            if (!preg_match('/^\w+$/D',$t) || !preg_match('/^\w+$/D',$c)) throw new DomainException('Unsupported dependency.');
            if ($this->rows("SELECT 1 FROM `$t` WHERE `$c`=? LIMIT 1 FOR UPDATE",[$id])) {
                throw new DomainException('This record is in use and cannot be removed.');
            }
        }
    }

    // Section, label, primary key, name, max length, active flag, order, description, extra option.
    private const LISTS = [
        'membership_status'=>['People','Membership statuses','StatusID','StatusName',50,true,true,'StatusDescription'],
        'membership_type'=>['People','Membership types','MshipTypeID','MshipTypeName',100,true,false,'MshipTypeDescription','RequiresApproval'],
        'family_relationship'=>['People','Family relationships','RelationshipID','RelationshipName',50,false,true],
        'education_level'=>['People','Education levels','LevelID','LevelName',100,true,true],
        'marital_status'=>['People','Marital statuses','StatusID','StatusName',50,true,true],
        'phone_type'=>['People','Phone types','TypeID','TypeName',50,false,true],
        'milestone_type'=>['People','Milestone types','MilestoneTypeID','TypeName',100,true,false,'Description'],
        'group_type'=>['Ministry','Group types','GroupTypeID','GroupTypeName',100,true,false,'GroupTypeDescription'],
        'volunteer_role'=>['Ministry','Volunteer roles','VolunteerRoleID','RoleName',150,true,false,'Description'],
        'contribution_type'=>['Finance','Contribution types','ContributionTypeID','ContributionTypeName',100,true,false,'ContributionTypeDescription','IsTaxDeductible'],
        'expense_category'=>['Finance','Expense categories','ExpCategoryID','CategoryName',100,true,false,'CategoryDescription'],
        'payment_method'=>['Finance','Payment methods','PaymentMethodID','PaymentMethodName',100,true,true,'PaymentMethodDescription','RequiresReference'],
        'pledge_type'=>['Finance','Pledge types','PledgeTypeID','PledgeTypeName',100,true,false,'Description'],
        'budget_item_category'=>['Finance','Budget categories','SubcategoryID','SubcategoryName',100,true,false,null,'CategoryType'],
        'document_category'=>['Resources','Document categories','CategoryID','CategoryName',100,false,false,'Description'],
        'asset_condition'=>['Resources','Asset conditions','ConditionID','ConditionName',50,false,true],
        'asset_status'=>['Resources','Asset statuses','StatusID','StatusName',50,false,true],
        'communication_channel'=>['Communications','Channels','ChannelID','ChannelName',50,true,true],
        'communication_status'=>['Communications','Delivery statuses','StatusID','StatusName',50,false,true],
    ];

    public static function catalog(): array
    {
        $result = [];
        foreach (self::LISTS as $key=>$spec) {
            [$section,$label,,,$length,$active,$ordered] = $spec;
            $result[] = compact('key','section','label','length','active','ordered')
                + ['description'=>isset($spec[7]),'option'=>$spec[8] ?? null];
        }
        return $result;
    }

    private function definition(string $key): array
    {
        return self::LISTS[$key] ?? throw new DomainException('Unknown reference list.');
    }

    private function protectedValue(string $key,string $value): bool
    {
        return match ($key) {
            'membership_status'=>strtolower($value)==='active',
            'communication_channel'=>in_array(strtolower($value),['in-app','inapp','email','sms'],true),
            'communication_status'=>in_array(strtolower($value),['draft','pending','sent','failed','delivered','simulated'],true),
            default=>false,
        };
    }

    public function values(string $key): array
    {
        $spec = $this->definition($key);
        [,,$pk,$name,,$active,$ordered] = $spec;
        $fields = [$pk.' AS id',$name.' AS name',($active?'IsActive':'1').' AS active',
            ($ordered?'DisplayOrder':'0').' AS position',($spec[7] ?? 'NULL').' AS description',
            ($spec[8] ?? 'NULL').' AS extra'];
        $rows = $this->rows('SELECT '.implode(',',$fields)." FROM $key ORDER BY position,name");
        foreach ($rows as &$row) $row['protected'] = $this->protectedValue($key,$row['name']);
        return $rows;
    }

    public function saveValue(string $key,int $id,array $input): int
    {
        $spec = $this->definition($key);
        [,,$pk,$name,$length,$active,$ordered] = $spec;
        $old = $id ? ($this->rows("SELECT * FROM $key WHERE $pk=? FOR UPDATE",[$id])[0]
            ?? throw new DomainException('Reference value not found.')) : [];
        $value = trim($input['name'] ?? '');
        if (!$value || mb_strlen($value)>$length) throw new DomainException("Enter a name of up to $length characters.");
        if ($id && $this->protectedValue($key,$old[$name])) throw new DomainException('This value is required by the application.');
        if ($this->rows("SELECT 1 FROM $key WHERE $name=? AND $pk<>? FOR UPDATE",[$value,$id])) {
            throw new DomainException('This name already exists in the list.');
        }
        $values = [$name=>$value];
        if ($active) {
            $flag = $input['active'] ?? $old['IsActive'] ?? 1;
            if (!in_array($flag,[0,1,false,true],true)) throw new DomainException('Invalid active flag.');
            $values['IsActive'] = (int)$flag;
        }
        if ($ordered) {
            $position = filter_var($input['position'] ?? $old['DisplayOrder'] ?? 0,FILTER_VALIDATE_INT);
            if ($position===false || $position<0 || $position>($key==='payment_method'?127:99999)) throw new DomainException('Invalid display order.');
            $values['DisplayOrder'] = $position;
        }
        if (isset($spec[7])) {
            $description = trim($input['description'] ?? $old[$spec[7]] ?? '');
            if (strlen($description)>65535) throw new DomainException('Description too long.');
            $values[$spec[7]] = $description;
        }
        if (isset($spec[8])) {
            $field = $spec[8];
            $extra = $input['extra'] ?? $old[$field] ?? 0;
            if ($field==='CategoryType') {
                if (!in_array($extra,['Income','Expense'],true)) throw new DomainException('Choose income or expense.');
                if ($id && $old[$field]!==$extra) $this->requireUnused($key,$id);
                $values[$field] = $extra;
            } else {
                if (!in_array($extra,[0,1,false,true],true)) throw new DomainException('Invalid reference option.');
                $values[$field] = (int)$extra;
            }
        }
        $action = $id?'REFERENCE_UPDATED':'REFERENCE_CREATED';
        $id = $this->persist($key,$pk,$id,$values);
        $this->log($action,$key,$id,['name'=>$value]);
        return $id;
    }

    public function deleteValue(string $key,int $id): void
    {
        [,,$pk,$name] = $this->definition($key);
        $value = $this->rows("SELECT $name label FROM $key WHERE $pk=? FOR UPDATE",[$id])[0]['label'] ?? null;
        if ($value===null || $this->protectedValue($key,$value)) throw new DomainException('Missing or protected value.');
        $this->requireUnused($key,$id);
        if ($key==='expense_category' && $this->rows('SELECT 1 FROM expense_category WHERE ParentCategoryID=?',[$id])) {
            throw new DomainException('Remove child categories first.');
        }
        $this->rows("DELETE FROM $key WHERE $pk=?",[$id]);
        $this->log('REFERENCE_DELETED',$key,$id,['name'=>$value]);
    }
}
