<?php
namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\DailyInventoryService;
use App\Services\OnCallWagePolicy;
use App\Services\AuditLogService;
use App\Controllers\Admin\ReportController;
use Throwable;

class OnCallController extends BaseController
{
    private function data(): array
    {
        $from=(string)($this->request->getGet('from')?:date('Y-m-01'));
        $to=(string)($this->request->getGet('to')?:date('Y-m-d'));
        DailyInventoryService::validateDate($from);DailyInventoryService::validateDate($to);
        if($from>$to)throw new \DomainException('Invalid date range.');
        $db=db_connect();
        $rows=$db->query('SELECT e.*,u.name recorder_name FROM on_call_work_entries e LEFT JOIN users u ON u.id=e.recorded_by WHERE work_date>=? AND work_date<=? ORDER BY work_date DESC,e.id DESC',[$from,$to])->getResultArray();
        $rate=$db->table('settings')->where('setting_key','on_call_hourly_rate')->get()->getRow('setting_value');
        return ['from'=>$from,'to'=>$to,'rows'=>$rows,'rate'=>$rate,'total'=>array_sum(array_column($rows,'total_payment'))];
    }
    public function index(): string { return $this->render('admin/on_call/index',$this->data()+['title'=>'On-call wages']); }
    private function periodLabel(string $from, string $to): string
    {
        $a = new \DateTimeImmutable($from);
        $b = new \DateTimeImmutable($to);
        if ($from === $to) return $a->format('M. j, Y');
        if ($a->format('Y-m') === $b->format('Y-m')) return $a->format('M. j').'-'.$b->format('j, Y');
        return $a->format($a->format('Y') === $b->format('Y') ? 'M. j' : 'M. j, Y').' - '.$b->format('M. j, Y');
    }
    public function printable(): string
    {
        $data = $this->data();
        $grouped = [];
        foreach ($data['rows'] as $row) {
            $key = json_encode([$row['staff_name'], $row['job_title'] ?? '', $row['hourly_rate']]);
            if (!isset($grouped[$key])) $grouped[$key] = ['staff_name'=>$row['staff_name'], 'job_title'=>$row['job_title'] ?? '', 'hourly_rate'=>$row['hourly_rate'], 'hours'=>0, 'minutes'=>0, 'amount'=>0];
            $grouped[$key]['hours'] += (int)$row['hours_rendered'];
            $grouped[$key]['minutes'] += (int)$row['additional_minutes'];
            $grouped[$key]['amount'] += (float)$row['total_payment'];
        }
        foreach ($grouped as &$row) {
            $row['hours'] += intdiv($row['minutes'], 60);
            $row['minutes'] %= 60;
        }
        unset($row);
        $settings = (new \App\Models\SettingModel())->getValues(['on_call_prepared_by_name','on_call_noted_by_name','on_call_approved_by_name'], '');
        return view('admin/on_call/print', $data + ['grouped'=>$grouped, 'period'=>$this->periodLabel($data['from'], $data['to']), 'signatories'=>$settings]);
    }
    public function export()
    {
        $d=$this->data();$stream=fopen('php://temp','w+');fwrite($stream,"\xEF\xBB\xBF");
        $put=static fn($row)=>fputcsv($stream,array_map([ReportController::class,'safeCsvCell'],$row),',','"','');
        $put(['On-call staff wages',$d['from'].' to '.$d['to']]);
        $put(['Staff','Job Title','Date','Hours','Additional minutes','Rate snapshot','Total payment','Remarks','Recorded by']);
        foreach($d['rows'] as $r)$put([$r['staff_name'],$r['job_title']??'',$r['work_date'],$r['hours_rendered'],$r['additional_minutes'],$r['hourly_rate'],$r['total_payment'],$r['remarks'],$r['recorder_name']]);
        $put(['GRAND TOTAL','','','','','',$d['total'],'','']);
        rewind($stream);$csv=stream_get_contents($stream);fclose($stream);
        return $this->response->setHeader('Content-Type','text/csv; charset=UTF-8')->setHeader('Content-Disposition','attachment; filename="on-call-'.$d['from'].'-'.$d['to'].'.csv"')->setBody($csv?:'');
    }
    public function save()
    {
        $name=trim((string)$this->request->getPost('staff_name'));
        $jobTitle=trim((string)$this->request->getPost('job_title'));
        $date=(string)$this->request->getPost('work_date');
        $hours=filter_var($this->request->getPost('hours_rendered'),FILTER_VALIDATE_INT);
        $minutes=filter_var($this->request->getPost('additional_minutes'),FILTER_VALIDATE_INT);
        $remarks=trim((string)$this->request->getPost('remarks'));
        $db=db_connect();$db->transBegin();
        try {
            DailyInventoryService::validateDate($date);
            if($name===''||mb_strlen($name)>150||$jobTitle===''||mb_strlen($jobTitle)>100||mb_strlen($remarks)>1000||$hours===false||$minutes===false)throw new \DomainException('Enter a valid name, job title, hours and minutes.');
            $rate=$db->table('settings')->where('setting_key','on_call_hourly_rate')->get()->getRow('setting_value');
            $payment=OnCallWagePolicy::calculate((int)$hours,(int)$minutes,$rate);
            $actor=(int)(session()->get('user')['id']??0);
            $db->table('on_call_work_entries')->insert(['staff_name'=>$name,'job_title'=>$jobTitle,'work_date'=>$date,'hours_rendered'=>$hours,'additional_minutes'=>$minutes,'hourly_rate'=>$rate,'total_payment'=>$payment,'remarks'=>$remarks,'recorded_by'=>$actor,'created_at'=>date('Y-m-d H:i:s'),'updated_at'=>date('Y-m-d H:i:s')]);
            (new AuditLogService($db))->record('on_call_entry_created','on_call_work_entry',(int)$db->insertID(),['staff_name'=>$name,'job_title'=>$jobTitle,'work_date'=>$date,'hours'=>$hours,'minutes'=>$minutes,'rate'=>$rate,'total'=>$payment],$actor);
            if(!$db->transStatus())throw new \RuntimeException('Could not save work entry.');
            $db->transCommit();return redirect()->to('/admin/on-call')->with('success','On-call payment recorded.');
        }catch(Throwable $e){$db->transRollback();return redirect()->to('/admin/on-call')->with('error',$e->getMessage());}
    }
}
