<?php
namespace App\Support\Invoices;

use Illuminate\Support\Str;
use RuntimeException;

/** Fixed transactional copy. No user text, amounts, reasons, attachments or tracking links. */
final class InvoiceDeliveryCopy
{
    public static function locale(?string $locale):string
    {
        $lang=strtolower(explode('-',str_replace('_','-',$locale??'en'))[0]);
        return in_array($lang,['en','km','zh','th','vi'],true)?$lang:'en';
    }
    public static function make(?string $locale,string $kind):array
    {
        if(!in_array($kind,['original','void'],true))throw new RuntimeException('Invalid document kind.');
        $v=$kind==='void';
        [$heading,$body,$button]=match(self::locale($locale)){
            'km'=>[$v?'វិក្កយបត្រត្រូវបានទុកជាមោឃៈ':'វិក្កយបត្ររបស់អ្នកបានត្រៀមរួចរាល់','សូមចូលគណនី Bambodia របស់អ្នក ដើម្បីមើលស្ថានភាព និងទាញយកឯកសារបច្ចុប្បន្ន។ សារនេះមិនមែនជាភស្តុតាងនៃការទូទាត់ទេ។','មើលវិក្កយបត្រ'],
            'zh'=>[$v?'发票已作废':'您的发票已准备就绪','请登录您的 Bambodia 账户查看当前状态并下载文件。此邮件不是付款凭证。','查看发票'],
            'th'=>[$v?'ใบแจ้งหนี้ถูกยกเลิก':'ใบแจ้งหนี้ของคุณพร้อมแล้ว','เข้าสู่บัญชี Bambodia เพื่อดูสถานะปัจจุบันและดาวน์โหลดเอกสาร อีเมลนี้ไม่ใช่หลักฐานการชำระเงิน','ดูใบแจ้งหนี้'],
            'vi'=>[$v?'Hóa đơn đã bị hủy':'Hóa đơn của bạn đã sẵn sàng','Đăng nhập tài khoản Bambodia để xem trạng thái hiện tại và tải tài liệu. Email này không phải bằng chứng thanh toán.','Xem hóa đơn'],
            default=>[$v?'Your invoice has been voided':'Your invoice is ready','Sign in to your Bambodia account to view the current status and download the document. This email is not proof of payment.','View invoice'],
        };
        return ['subject'=>$heading,'heading'=>$heading,'body'=>$body,'button'=>$button];
    }
    public static function url(string $id):string
    {
        $base=rtrim((string)config('app.url'),'/');
        $parts=parse_url($base);
        $valid=is_array($parts)&&isset($parts['scheme'],$parts['host'])&&!isset($parts['user'],$parts['pass'],$parts['query'],$parts['fragment'])
            && !isset($parts['path']) && !preg_match('/[\x00-\x20\x7f\\\\]/',$base)
            && ($parts['scheme']==='https'||(app()->environment('testing')&&$parts['scheme']==='http'&&in_array($parts['host'],['127.0.0.1','localhost'],true)));
        if(!$valid||!Str::isUuid($id))throw new RuntimeException('Invalid private invoice URL.');
        return $base.'/account/invoices/'.$id;
    }
}
