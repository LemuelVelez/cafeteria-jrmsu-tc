<?php
namespace App\Controllers\Admin;

use App\Controllers\BaseController;
use App\Services\AuditLogService;
use App\Services\DailyInventoryService;
use App\Services\InventorySalesReportService as Report;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use Throwable;
use ZipArchive;

class InventorySalesReportController extends BaseController
{
    private const W = 'http://schemas.openxmlformats.org/wordprocessingml/2006/main';

    private function data(): array
    {
        $date = (string)($this->request->getGet('date') ?: date('Y-m-d'));
        DailyInventoryService::validateDate($date);
        return (new Report())->build($date);
    }

    public function index(): string
    {
        return $this->render('admin/reports/inventory_sales/index',['title'=>'Inventory & Sales Report','report'=>$this->data()]);
    }

    public function printable(): string
    {
        return view('admin/reports/inventory_sales/print',['report'=>$this->data()]);
    }

    public function export()
    {
        $template = APPPATH.'Templates/inventory_sales_report_template.docx';
        if (!is_file($template)) return redirect()->back()->with('error','Report template is missing.');
        $temp = null;
        $zip = new ZipArchive();
        $opened = false;
        try {
            $report = $this->data();
            $temp = tempnam(WRITEPATH.'cache','isr');
            if ($temp === false || !copy($template,$temp)) throw new RuntimeException('Could not copy report template.');
            if ($zip->open($temp)!==true) throw new RuntimeException('Could not open report template.');
            $opened = true;
            $xml = $zip->getFromName('word/document.xml');
            $dom = new DOMDocument();
            if ($xml===false || !$dom->loadXML($xml,LIBXML_NONET)) throw new RuntimeException('Invalid report template.');
            $xpath = new DOMXPath($dom);
            $xpath->registerNamespace('w',self::W);
            $this->fillParagraphs($xpath,$report);
            $this->fillTable($xpath,$report);
            $updated = $dom->saveXML();
            if ($updated===false || !$zip->addFromString('word/document.xml',$updated)) throw new RuntimeException('Could not write report document.');
            if (!$zip->close()) throw new RuntimeException('Could not finish report document.');
            $opened = false;
            $body = file_get_contents($temp);
            if ($body===false) throw new RuntimeException('Could not read exported report.');
            (new AuditLogService())->record('inventory_sales_report_exported','inventory_sales_report',null,['date'=>$report['date']]);
            return $this->response
                ->setHeader('Content-Type','application/vnd.openxmlformats-officedocument.wordprocessingml.document')
                ->setHeader('Content-Disposition','attachment; filename="inventory-sales-report-'.$report['date'].'.docx"')
                ->setBody($body);
        } catch (Throwable $e) {
            log_message('error','Inventory sales report export failed: {message}',['message'=>$e->getMessage()]);
            return redirect()->back()->with('error','The inventory and sales report could not be exported.');
        } finally {
            if ($opened) $zip->close();
            if (is_string($temp) && is_file($temp)) unlink($temp);
        }
    }

    private function fillParagraphs(DOMXPath $xpath,array $report): void
    {
        foreach ($xpath->query('/w:document/w:body/w:p') as $paragraph) {
            $texts = $xpath->query('.//w:t',$paragraph);
            $original = '';
            foreach ($texts as $text) $original .= $text->textContent;
            if (trim($original)==='_______________________________') {
                $replacement = $report['day_label'];
                // The sample's underscores stand in for an underline beneath the date.
                $run = $texts->item(0)->parentNode;
                $properties = $xpath->query('./w:rPr',$run)->item(0);
                if (!$properties) $properties = $run->insertBefore($run->ownerDocument->createElementNS(self::W,'w:rPr'),$run->firstChild);
                if (!$xpath->query('./w:u',$properties)->length) {
                    $underline = $run->ownerDocument->createElementNS(self::W,'w:u');
                    $underline->setAttributeNS(self::W,'w:val','single');
                    $properties->appendChild($underline);
                }
            } elseif (str_contains($original,'REBECCA ALBERCA') && str_contains($original,'MA. RACHEL L. OLIVAR')) {
                $replacement = strtr($original,['REBECCA ALBERCA'=>mb_strtoupper($report['prepared_by']),
                    'MA. RACHEL L. OLIVAR'=>mb_strtoupper($report['checked_by'])]);
            } else continue;
            foreach ($texts as $i=>$text) {
                $this->setText($text,$i===0?$replacement:'');
            }
        }
    }

    private function fillTable(DOMXPath $xpath,array $report): void
    {
        $table = $xpath->query('(/w:document/w:body//w:tbl)[1]')->item(0);
        if (!$table) throw new RuntimeException('Report table is missing.');
        $rows = iterator_to_array($xpath->query('./w:tr',$table));
        $groupTemplate = $itemTemplate = $credit = $grand = null;
        foreach ($rows as $row) {
            $label = '';
            foreach ($xpath->query('./w:tc[1]//w:t',$row) as $text) $label .= $text->textContent;
            switch (trim($label)) {
                case 'Soft drinks': $groupTemplate = $row->cloneNode(true); break;
                case 'swakto': $itemTemplate = $row->cloneNode(true); break;
                case 'Credit Payment': $credit = $row; break;
                case 'GRAND TOTAL': $grand = $row; break;
            }
        }
        if (!$groupTemplate || !$itemTemplate || !$credit || !$grand) throw new RuntimeException('Report template rows are missing.');
        foreach (array_slice($rows,1) as $row) {
            if ($row===$credit || $row->isSameNode($credit)) break;
            $table->removeChild($row);
        }
        foreach ($report['groups'] as $name=>$items) {
            $row = $groupTemplate->cloneNode(true);
            $this->writeRow($xpath,$row,Report::groupCells($name));
            $table->insertBefore($row,$credit);
            foreach ($items as $item) {
                $row = $itemTemplate->cloneNode(true);
                $this->writeRow($xpath,$row,Report::itemCells($item));
                $table->insertBefore($row,$credit);
            }
        }
        $this->writeRow($xpath,$credit,Report::creditCells($report));
        $this->writeRow($xpath,$grand,Report::grandCells($report));
        foreach ($xpath->query('./w:tc/w:p[1]/w:r[1]',$grand) as $run) {
            $properties = $xpath->query('./w:rPr',$run)->item(0);
            if (!$properties) $properties = $run->insertBefore($run->ownerDocument->createElementNS(self::W,'w:rPr'),$run->firstChild);
            if (!$xpath->query('./w:b',$properties)->length) $properties->appendChild($run->ownerDocument->createElementNS(self::W,'w:b'));
        }
    }

    private function writeRow(DOMXPath $xpath,DOMElement $row,array $values): void
    {
        $cells = $xpath->query('./w:tc',$row);
        if ($cells->length!==count($values)) throw new RuntimeException('Unexpected report column count.');
        foreach ($cells as $i=>$cell) $this->writeCell($xpath,$cell,(string)$values[$i]);
    }

    private function writeCell(DOMXPath $xpath,DOMElement $cell,string $value): void
    {
        $dom = $cell->ownerDocument;
        $paragraph = $xpath->query('./w:p[1]',$cell)->item(0);
        if (!$paragraph) $paragraph = $cell->appendChild($dom->createElementNS(self::W,'w:p'));
        $runs = iterator_to_array($xpath->query('./w:r',$paragraph));
        $run = $runs[0]??null;
        if (!$run) {
            $run = $paragraph->appendChild($dom->createElementNS(self::W,'w:r'));
            $properties = $xpath->query('./w:pPr/w:rPr | ./w:tcPr/w:rPr',$paragraph)->item(0)
                ?? $xpath->query('./w:tcPr/w:rPr',$cell)->item(0);
            if ($properties) $run->appendChild($properties->cloneNode(true));
        }
        $text = $xpath->query('./w:t[1]',$run)->item(0);
        if (!$text) $text = $run->appendChild($dom->createElementNS(self::W,'w:t'));
        $this->setText($text,$value);
        foreach (iterator_to_array($xpath->query('./w:t',$run)) as $other) {
            if (!$other->isSameNode($text)) $run->removeChild($other);
        }
        foreach (array_slice($runs,1) as $other) $paragraph->removeChild($other);
    }

    private function setText(DOMElement $text,string $value): void
    {
        // Text nodes safely handle ampersands and other XML special characters.
        $value = preg_replace('/[^\x{9}\x{A}\x{D}\x{20}-\x{D7FF}\x{E000}-\x{FFFD}\x{10000}-\x{10FFFF}]/u','',$value) ?? '';
        while ($text->firstChild) $text->removeChild($text->firstChild);
        $text->appendChild($text->ownerDocument->createTextNode($value));
        $text->setAttributeNS('http://www.w3.org/XML/1998/namespace','xml:space','preserve');
    }
}
