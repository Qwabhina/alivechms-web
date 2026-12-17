<?php
declare(strict_types=1);

namespace AliveChMS\Core\Financial;

use AliveChMS\Core\Identity\Administration;
use AliveChMS\Core\Identity\Auth;
use AliveChMS\Core\System\Database;
use AliveChMS\Core\System\ResponseHelper;
use DomainException;

final class FinanceWorkflow extends Administration
{
    public static function run(callable $operation): array
    {
        $service = new self(Database::getInstance()->getConnection(),Auth::getCurrentUserId(),Auth::getCurrentMemberId());
        try {
            return $service->atomic(fn() => $operation($service));
        } catch (DomainException $e) {
            ResponseHelper::error($e->getMessage(),422);
        }
    }

    private function one(string $sql,array $args): array
    {
        return $this->rows($sql,$args)[0] ?? throw new DomainException('The record is unavailable or no longer eligible.');
    }

    private function period(int $id,array $data=[]): array
    {
        $year=$this->one("SELECT f.* FROM fiscal_year f JOIN branch b USING(BranchID)
            WHERE FiscalYearID=? AND Status='Active' AND b.IsActive=1 FOR UPDATE",[$id]);
        if ((int)($data['branch_id'] ?? $year['BranchID']) !== (int)$year['BranchID']
            || (int)($data['fiscal_year_id'] ?? $id) !== $id) throw new DomainException('Fiscal year and branch must match.');
        return $year;
    }

    private function amount(mixed $value): string
    {
        if (!is_scalar($value) || is_bool($value) || !preg_match('/^\d{1,10}(?:\.\d{1,2})?$/D',(string)$value) || $value<=0)
            throw new DomainException('Use a positive amount with at most two decimal places.');
        return (string)$value;
    }

    private function cents(string $value): int
    {
        [$whole,$fraction]=explode('.',$value.'.');
        return (int)$whole*100+(int)str_pad($fraction,2,'0');
    }

    private function date(mixed $value,?array $period=null): string
    {
        if (!is_string($value) || !preg_match('/^\d{4}-\d\d-\d\d$/D',$value) || date('Y-m-d',strtotime($value) ?: 0)!==$value)
            throw new DomainException('Enter a valid date.');
        if ($period && ($value<$period['StartDate'] || $value>$period['EndDate'] || $value>date('Y-m-d')))
            throw new DomainException('Choose a date in the active fiscal year up to today.');
        return $value;
    }

    private function title(mixed $value,int $limit): string
    {
        if (!is_string($value) || trim($value)==='' || mb_strlen($value)>$limit)
            throw new DomainException("Enter a name up to $limit characters.");
        return trim($value);
    }

    private function decision(array $data): array
    {
        $status=match ($data['action'] ?? '') {
            'approve'=>'Approved','reject'=>'Rejected',default=>throw new DomainException('Choose approve or reject.')
        };
        $remarks=trim($data['remarks'] ?? '');
        if (mb_strlen($remarks)>500) throw new DomainException('Limit comments to 500 characters.');
        return [$status,$remarks];
    }

    public function expense(string $action,int $id,array $data): array
    {
        if ($action!=='create' && $id<1) throw new DomainException('Select an expense.');
        $old=$id ? $this->one("SELECT * FROM expense WHERE ExpID=? AND Deleted=0 AND ApprovalStatus IN ('Pending','Pending Approval') FOR UPDATE",[$id]) : [];
        $fy=(int)($old['FiscalYearID'] ?? $data['fiscal_year_id'] ?? 0);
        $year=$this->period($fy,$data);
        if ($action==='review') {
            [$status,$remarks]=$this->decision($data);
            $this->rows('UPDATE expense SET ApprovalStatus=? WHERE ExpID=?',[$status,$id]);
            $this->rows('INSERT INTO expense_approval(ExpID,ApproverID,ApprovalStatus,ApprovalComments) VALUES(?,?,?,?)',
                [$id,$this->member,$status,$remarks]);
            $action=$data['action'];
        } elseif ($action==='delete') {
            $this->rows('UPDATE expense SET Deleted=1,DeletedAt=NOW(),DeletedBy=? WHERE ExpID=?',[$this->member,$id]);
        } elseif ($action==='cancel') {
            $this->rows("UPDATE expense SET ApprovalStatus='Cancelled' WHERE ExpID=?",[$id]);
        } else {
            $category=(int)($data['category_id'] ?? $old['ExpCategoryID'] ?? 0);
            $this->one('SELECT 1 FROM expense_category WHERE ExpCategoryID=? AND IsActive=1',[$category]);
            $fields=[$this->title($data['title'] ?? $old['ExpTitle'] ?? '',100),$data['purpose'] ?? $old['ExpDescription'] ?? '',
                $this->amount($data['amount'] ?? $old['ExpAmount'] ?? null),$this->date($data['expense_date'] ?? $old['ExpDate'] ?? null,$year),$category];
            if ($id) {
                $this->rows('UPDATE expense SET ExpTitle=?,ExpDescription=?,ExpAmount=?,ExpDate=?,ExpCategoryID=? WHERE ExpID=?',[...$fields,$id]);
            } else {
                $this->rows("INSERT INTO expense(ExpTitle,ExpDescription,ExpAmount,ExpDate,ExpCategoryID,FiscalYearID,BranchID,RequestedBy,ApprovalStatus)
                    VALUES(?,?,?,?,?,?,?,?,'Pending')",[...$fields,$fy,$year['BranchID'],$this->member]);
                $id=(int)$this->db->lastInsertId();
            }
        }
        $this->log('expense.'.$action,'expense',$id,['reason'=>$data['reason'] ?? null]);
        return ['status'=>'success','expense_id'=>$id];
    }

    public function pledge(int $id,array $data): array
    {
        $old=$id ? $this->one("SELECT * FROM pledge WHERE PledgeID=? AND Status='Active' FOR UPDATE",[$id]) : [];
        $fy=(int)($old['FiscalYearID'] ?? $data['fiscal_year_id'] ?? 0);
        $year=$this->period($fy,$data);
        $amount=$this->amount($data['amount'] ?? $old['PledgeAmount'] ?? null);
        $start=$this->date($data['pledge_date'] ?? $old['PledgeDate'] ?? null,$year);
        $due=array_key_exists('due_date',$data)?$data['due_date']:($old['DueDate'] ?? null);
        $due=$due ? $this->date($due) : null;
        if ($due && $due<$start) throw new DomainException('Due date cannot precede the pledge.');
        $fields=[$amount,$start,$due,$data['description'] ?? $old['Description'] ?? ''];
        if (!$id) {
            $member=(int)($data['member_id'] ?? 0);
            $type=(int)($data['pledge_type_id'] ?? 0);
            $this->one('SELECT 1 FROM churchmember WHERE MbrID=? AND BranchID=? AND Deleted=0',[$member,$year['BranchID']]);
            $this->one('SELECT 1 FROM pledge_type WHERE PledgeTypeID=? AND IsActive=1',[$type]);
            $this->rows('INSERT INTO pledge(PledgeAmount,PledgeDate,DueDate,Description,MbrID,PledgeTypeID,FiscalYearID,CreatedBy)
                VALUES(?,?,?,?,?,?,?,?)',[...$fields,$member,$type,$fy,$this->member]);
            $id=(int)$this->db->lastInsertId();
        } else {
            $paid=$this->payments($id);
            if ($paid['first_date'] && ($start>$paid['first_date'] || $this->cents($amount)<$this->cents($paid['paid'])))
                throw new DomainException('Pledge conflicts with recorded payments.');
            $status=$this->cents($amount)===$this->cents($paid['paid'])?'Fulfilled':'Active';
            $this->rows('UPDATE pledge SET PledgeAmount=?,PledgeDate=?,DueDate=?,Description=?,Status=? WHERE PledgeID=?',[...$fields,$status,$id]);
        }
        $this->log($old?'pledge.edit':'pledge.create','pledge',$id);
        return ['status'=>'success','pledge_id'=>$id];
    }

    private function payments(int $id): array
    {
        return $this->one('SELECT COALESCE(SUM(PaymentAmount),0) paid, MIN(PaymentDate) first_date FROM pledge_payment WHERE PledgeID=? FOR UPDATE',[$id]);
    }

    public function payment(int $id,array $data): array
    {
        $p=$this->one("SELECT * FROM pledge WHERE PledgeID=? AND Status='Active' FOR UPDATE",[$id]);
        $year=$this->period((int)$p['FiscalYearID'],$data);
        $date=$this->date($data['payment_date'] ?? null,$year);
        if ($date<$p['PledgeDate']) throw new DomainException('Payment predates the pledge.');
        $amount=$this->amount($data['amount'] ?? null);
        $remaining=$this->cents($p['PledgeAmount'])-$this->cents($this->payments($id)['paid'])-$this->cents($amount);
        if ($remaining<0) throw new DomainException('Payment exceeds the balance.');
        $link=!empty($data['contribution_id'])?(int)$data['contribution_id']:null;
        if ($link!==null) {
            $this->one('SELECT 1 FROM contribution WHERE ContributionID=? AND MbrID=? AND FiscalYearID=? AND Deleted=0
                AND ContributionAmount=? AND ContributionDate=? FOR UPDATE',[$link,$p['MbrID'],$p['FiscalYearID'],$amount,$date]);
            if ($this->rows('SELECT 1 FROM pledge_payment WHERE ContributionID=? FOR UPDATE',[$link]))
                throw new DomainException('Contribution already applied.');
        }
        $this->rows('INSERT INTO pledge_payment(PledgeID,PaymentAmount,PaymentDate,RecordedBy,Notes,ContributionID) VALUES(?,?,?,?,?,?)',
            [$id,$amount,$date,$this->member,$data['notes'] ?? '',$link]);
        $payment=(int)$this->db->lastInsertId();
        if (!$remaining) $this->rows("UPDATE pledge SET Status='Fulfilled' WHERE PledgeID=?",[$id]);
        $this->log('pledge.payment','pledge',$id,['payment_id'=>$payment,'amount'=>$amount]);
        return ['status'=>'success','payment_id'=>$payment];
    }

    private function line(int $id,array $item,int $line=0): void
    {
        $category=(int)($item['subcategory_id'] ?? 0);
        $type=$this->one('SELECT CategoryType FROM budget_item_category WHERE SubcategoryID=? AND IsActive=1',[$category])['CategoryType'];
        if (($item['type'] ?? $type)!==$type) throw new DomainException('Category type mismatch.');
        $args=[$this->title($item['category'] ?? '',200),$this->amount($item['amount'] ?? null),$type,$category,$id];
        if ($line) {
            $this->rows('UPDATE budget_item SET ItemName=?,Amount=?,CategoryType=?,SubcategoryID=? WHERE BudgetID=? AND ItemID=?',[...$args,$line]);
        } else {
            $this->rows('INSERT INTO budget_item(ItemName,Amount,CategoryType,SubcategoryID,BudgetID) VALUES(?,?,?,?,?)',$args);
        }
    }

    public function budget(string $action,int $id,array $data=[],int $line=0): array
    {
        if ($action!=='create' && $id<1) throw new DomainException('Select a budget.');
        if (in_array($action,['edit','delete'],true) && $line<1) throw new DomainException('Select a line item.');
        $old=$id ? $this->one('SELECT * FROM church_budget WHERE BudgetID=? FOR UPDATE',[$id]) : [];
        $fy=(int)($old['FiscalYearID'] ?? $data['fiscal_year_id'] ?? 0);
        $year=$this->period($fy,$data);
        if ($id && $old['BudgetStatus']!==($action==='review'?'Submitted':'Draft'))
            throw new DomainException('Budget is no longer eligible for this action.');
        if ($line) $this->one('SELECT 1 FROM budget_item WHERE ItemID=? AND BudgetID=?',[$line,$id]);
        switch ($action) {
            case 'create':
                if (empty($data['items']) || !is_array($data['items'])) throw new DomainException('Add at least one item.');
                $this->rows('INSERT INTO church_budget(BudgetTitle,BudgetSummary,FiscalYearID,BranchID,CreatedBy) VALUES(?,?,?,?,?)',
                    [$this->title($data['title'] ?? '',300),$data['description'] ?? '',$fy,$year['BranchID'],$this->member]);
                $id=(int)$this->db->lastInsertId();
                foreach ($data['items'] as $item) {
                    if (!is_array($item)) throw new DomainException('Invalid budget line.');
                    $this->line($id,$item);
                }
                break;
            case 'update':
                $this->rows('UPDATE church_budget SET BudgetTitle=?,BudgetSummary=? WHERE BudgetID=?',
                    [$this->title($data['title'] ?? $old['BudgetTitle'],300),$data['description'] ?? $old['BudgetSummary'],$id]);
                break;
            case 'add':
            case 'edit':
                $this->line($id,$data,$line);
                break;
            case 'delete':
                $this->rows('DELETE FROM budget_item WHERE BudgetID=? AND ItemID=?',[$id,$line]);
                break;
            case 'submit':
                $this->one('SELECT 1 FROM budget_item WHERE BudgetID=?',[$id]);
                $this->rows("UPDATE church_budget SET BudgetStatus='Submitted' WHERE BudgetID=?",[$id]);
                break;
            case 'review':
                [$status,$remarks]=$this->decision($data);
                $this->rows('UPDATE church_budget SET BudgetStatus=? WHERE BudgetID=?',[$status,$id]);
                $this->rows('INSERT INTO budget_approval(BudgetID,ApprovedBy,ApprovalStatus,ApprovalComments,ApprovedAt) VALUES(?,?,?,?,NOW())',
                    [$id,$this->member,$status,$remarks]);
                $action=$data['action'];
                break;
            default: throw new DomainException('Unknown budget action.');
        }
        $this->rows('UPDATE church_budget SET TotalAmount=(SELECT COALESCE(SUM(Amount),0) FROM budget_item WHERE BudgetID=?) WHERE BudgetID=?',[$id,$id]);
        $this->log('budget.'.$action,'budget',$id);
        return ['status'=>'success','budget_id'=>$id];
    }
}
