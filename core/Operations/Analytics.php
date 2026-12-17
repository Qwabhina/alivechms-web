<?php
declare(strict_types=1);

namespace AliveChMS\Core\Operations;

use DomainException;
use PDO;

final class Analytics
{
    public function __construct(private PDO $db) {}

    private function rows(string $sql, array $args=[]): array
    {
        $query=$this->db->prepare($sql);
        $query->execute($args);
        return $query->fetchAll(PDO::FETCH_ASSOC);
    }

    private function date(string $value): string
    {
        if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D',$value,$m)
            || !checkdate((int)$m[2],(int)$m[3],(int)$m[1]) || $value>date('Y-m-d')) {
            throw new DomainException('Select a valid date up to today.');
        }
        return $value;
    }

    public function report(string $kind,array $filters): array
    {
        foreach ($filters as $value) {
            if (!is_scalar($value)) throw new DomainException('Invalid report filter.');
        }
        $from=$this->date($filters['from'] ?? date('Y-m-01',strtotime('first day of -11 months')));
        $to=$this->date($filters['to'] ?? date('Y-m-d'));
        if ($from>$to) throw new DomainException('Start date must be on or before end date.');
        $branches=$this->rows('SELECT BranchID id, BranchName label FROM branch ORDER BY BranchName');
        $statuses=$this->rows('SELECT StatusID id, StatusName label FROM membership_status ORDER BY DisplayOrder,StatusID');
        $genders=array_column($this->rows('SELECT DISTINCT MbrGender FROM churchmember WHERE Deleted=0 AND MbrGender IS NOT NULL ORDER BY MbrGender'),'MbrGender');
        $where=['m.Deleted=0'];
        $args=[];
        foreach (['branch'=>[$kind==='membership'?'m.BranchID':'e.BranchID',array_column($branches,'id')],
                  'status'=>['m.MbrMembershipStatusID',array_column($statuses,'id')],
                  'gender'=>['m.MbrGender',$genders]] as $key=>[$column,$options]) {
            $value=(string)($filters[$key] ?? '');
            if ($value==='') continue;
            if (!in_array($value,array_map('strval',$options),true)) throw new DomainException("Invalid $key.");
            $where[]="$column=?";
            $args[]=$value;
        }
        $age=$filters['age'] ?? '';
        if ($age!=='') {
            $rule=match ($age) {
                'Under 18'=>'BETWEEN 0 AND 17','18–34'=>'BETWEEN 18 AND 34',
                '35–59'=>'BETWEEN 35 AND 59','60+'=>'>=60',
                default=>throw new DomainException('Invalid age group.')
            };
            $where[]="TIMESTAMPDIFF(YEAR,m.MbrDateOfBirth,?) $rule";
            $args[]=$to;
        }
        $condition=implode(' AND ',$where);
        $result=match ($kind) {
            'membership'=>$this->membership($from,$to,$condition,$args),
            'attendance'=>$this->attendance($from,$to,$condition,$args),
            default=>throw new DomainException('Unknown report.')
        };
        return compact('from','to','branches','statuses','genders')+$result;
    }

    private function membership(string $from,string $to,string $where,array $args): array
    {
        // Only current statuses survive in the schema. Never infer historical exits.
        $groups=$this->rows("SELECT b.BranchID,b.BranchName,s.StatusName,COALESCE(m.MbrGender,'Unknown') gender,
            IF(m.MbrRegistrationDate<?,NULL,DATE_FORMAT(m.MbrRegistrationDate,'%Y-%m')) month,
            COUNT(*) n FROM churchmember m JOIN branch b USING(BranchID)
            JOIN membership_status s ON s.StatusID=m.MbrMembershipStatusID
            WHERE m.MbrRegistrationDate<=? AND $where
            GROUP BY b.BranchID,b.BranchName,s.StatusName,gender,month ORDER BY b.BranchName,month",[$from,$to,...$args]);
        $byBranch=$months=$byStatus=$byGender=[];
        $total=$active=$joined=$retained=0;
        foreach ($groups as $g) {
            $id=$g['BranchID'];
            $byBranch[$id]??=['Branch'=>$g['BranchName'],'Members'=>0,'Active now'=>0,'Joined'=>0,'Earlier active'=>0];
            $n=(int)$g['n'];
            $total+=$n;
            $byBranch[$id]['Members']+=$n;
            $isActive=$g['StatusName']==='Active';
            if ($isActive) {
                $active+=$n;
                $byBranch[$id]['Active now']+=$n;
            }
            if ($g['month']!==null) {
                $joined+=$n;
                $byBranch[$id]['Joined']+=$n;
                $months[$g['month']]=($months[$g['month']] ?? 0)+$n;
            } elseif ($isActive) {
                $retained+=$n;
                $byBranch[$id]['Earlier active']+=$n;
            }
            $byStatus[$g['StatusName']]=($byStatus[$g['StatusName']] ?? 0)+$n;
            $byGender[$g['gender']]=($byGender[$g['gender']] ?? 0)+$n;
        }
        $earlier=$total-$joined;
        $trend=[];
        $running=$earlier;
        ksort($months);
        foreach ($months as $month=>$n) {
            $running+=$n;
            $trend[]=['Month'=>$month,'Registered'=>$n,'Cumulative'=>$running];
        }
        $breakdown=static function(array $counts,string $label): array {
            $rows=[];
            foreach ($counts as $key=>$n) $rows[]=[$label=>$key,'Members'=>$n];
            return $rows;
        };
        return ['metrics'=>['Registered by end'=>$total,'Active now'=>$active,'New registrations'=>$joined,
            'Registration growth'=>$earlier?round(100*$joined/$earlier,1).'%':'—',
            'Earlier cohort active now'=>$earlier?round(100*$retained/$earlier,1).'%':'—'],
            'tables'=>['Branch comparison'=>array_values($byBranch),'Registration months'=>$trend,
                'Current membership status'=>$breakdown($byStatus,'Status'),'Gender'=>$breakdown($byGender,'Gender')]];
    }

    private function attendance(string $from,string $to,string $where,array $args): array
    {
        // One latest mark per event/member. Aggregate only, never return member IDs.
        $marks=$this->rows("SELECT e.EventID,e.EventName,DATE(e.EventDateTime) day,e.BranchID,
            COALESCE(b.BranchName,'Unassigned') branch,a.MbrID,a.Status
            FROM church_event e LEFT JOIN branch b USING(BranchID)
            JOIN event_attendance a ON e.EventID=a.EventID
            JOIN churchmember m ON m.MbrID=a.MbrID
            WHERE e.Deleted=0 AND e.EventDateTime>=? AND e.EventDateTime<DATE_ADD(?,INTERVAL 1 DAY)
            AND e.EventDateTime<=NOW() AND $where
            AND NOT EXISTS (SELECT 1 FROM event_attendance newer WHERE newer.EventID=a.EventID
                AND newer.MbrID=a.MbrID AND newer.AttendanceID>a.AttendanceID)
            ORDER BY e.EventDateTime DESC,e.EventID",[$from,$to,...$args]);
        $events=$branches=$people=$local=$months=[];
        $visits=$late=$absent=0;
        foreach ($marks as $row) {
            $event=$row['EventID'];
            $branch=$row['BranchID'] ?? 0;
            $member=$row['MbrID'];
            $month=substr($row['day'],0,7);
            $events[$event]??=['Event'=>$row['EventName'],'Date'=>$row['day'],'Branch'=>$row['branch'],'Visits'=>0,'Late'=>0,'Absent'=>0];
            $branches[$branch]??=['Branch'=>$row['branch'],'Visits'=>0,'Unique'=>0,'Repeat'=>0,'Absent'=>0];
            $months[$month]??=['Month'=>$month,'Visits'=>0,'Late'=>0,'Absent'=>0];
            $status=$row['Status'];
            if ($status==='Absent') {
                $absent++;
                $events[$event]['Absent']++;
                $branches[$branch]['Absent']++;
                $months[$month]['Absent']++;
                continue;
            }
            if (!in_array($status,['Present','Late'],true)) continue;
            $visits++;
            $events[$event]['Visits']++;
            $branches[$branch]['Visits']++;
            $months[$month]['Visits']++;
            if ($status==='Late') {
                $late++;
                $events[$event]['Late']++;
                $months[$month]['Late']++;
            }
            $people[$member]=($people[$member] ?? 0)+1;
            $count=$local[$branch][$member]=($local[$branch][$member] ?? 0)+1;
            if ($count===1) $branches[$branch]['Unique']++;
            if ($count===2) $branches[$branch]['Repeat']++;
        }
        ksort($months);
        return ['metrics'=>['Events with marks'=>count($events),'Visits'=>$visits,'Unique attendees'=>count($people),
            'Repeat attendees'=>count(array_filter($people,fn($n)=>$n>=2)),'Late'=>$late,'Absent'=>$absent],
            'tables'=>['Branch comparison'=>array_values($branches),'Attendance months'=>array_values($months),'Event breakdown'=>array_values($events)]];
    }
}
