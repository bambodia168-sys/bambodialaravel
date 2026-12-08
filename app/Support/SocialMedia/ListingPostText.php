<?php

namespace App\Support\SocialMedia;

use App\Support\BuilderContent;
use DOMDocument;
use DOMElement;
use DOMNode;

final class ListingPostText
{
    // Convert the same sanitized source used by the public listing into portable text.
    // No provider markup, embedded HTML, scripts, remote fetches or invented facts.
    public static function description(?string $html,string $plain): string
    {
        $safe=BuilderContent::sanitize($html);
        if(!$safe && preg_match('~</?(?:p|div|br|ul|ol|li|h[1-4]|blockquote)\b~i',$plain))
            $safe=BuilderContent::sanitize($plain);
        if($safe){
            $document=new DOMDocument('1.0','UTF-8');
            $previous=libxml_use_internal_errors(true);
            try{
                $document->loadHTML('<?xml encoding="UTF-8"?><div id="smm-text-root">'.$safe.'</div>',LIBXML_NONET|LIBXML_NOERROR|LIBXML_NOWARNING);
                $root=(new \DOMXPath($document))->query('//*[@id="smm-text-root"]')?->item(0);
                if($root)$plain=self::children($root);
            }finally{libxml_clear_errors();libxml_use_internal_errors($previous);}
        }else{
            $plain=html_entity_decode(strip_tags($plain),ENT_QUOTES|ENT_HTML5,'UTF-8');
        }
        $plain=str_replace(["\r\n","\r","\xc2\xa0"],["\n","\n",' '],$plain);
        $plain=preg_replace('/[\x00-\x08\x0b\x0c\x0e-\x1f\x7f]/u','',$plain)??'';
        // Preserve actual legacy line breaks and split explicit inline bullet separators.
        $plain=preg_replace('/[ \t]+•[ \t]+/u',"\n• ",$plain)??'';
        $plain=preg_replace('/[ \t]+\n|\n[ \t]+(?=\n)/u',"\n",$plain)??'';
        $plain=preg_replace('/\n{3,}/',"\n\n",$plain)??'';
        return trim($plain);
    }

    private static function children(DOMNode $node): string
    {
        $result='';
        foreach($node->childNodes as $child)$result.=self::render($child);
        return $result;
    }

    private static function render(DOMNode $node): string
    {
        if($node->nodeType===XML_TEXT_NODE)return preg_replace('/\s+/u',' ',$node->nodeValue??'')??'';
        if(!$node instanceof DOMElement)return '';
        $tag=strtolower($node->tagName);
        if(in_array($tag,['iframe','script','style'],true))return '';
        if($tag==='br')return "\n";
        if($tag==='hr')return "\n\n";
        if($tag==='pre')return "\n\n".trim($node->textContent)."\n\n";
        if(in_array($tag,['ul','ol'],true)){
            $lines=[];$i=0;
            foreach($node->childNodes as $child){
                if(!$child instanceof DOMElement||strtolower($child->tagName)!=='li')continue;
                $i++;
                $text=trim(self::children($child));
                if($text!=='')$lines[]=($tag==='ol'?$i.'. ':'• ').$text;
            }
            return "\n".implode("\n",$lines)."\n\n";
        }
        $text=self::children($node);
        if(in_array($tag,['h1','h2','h3','h4','p','div','blockquote','table'],true))return "\n\n".trim($text)."\n\n";
        if($tag==='tr')return "\n".trim($text," \t|")."\n";
        if(in_array($tag,['td','th'],true))return trim($text).' | ';
        return $text;
    }

    // Respect the destination budget; avoid splitting words or removing the URL/CTA.
    public static function excerpt(string $text,int $limit,bool $utf16=false): string
    {
        $units=fn(string $s):int=>$utf16?(int)(strlen(mb_convert_encoding($s,'UTF-16LE','UTF-8'))/2):mb_strlen($s);
        if($limit<=0)return '';
        if($units($text)<=$limit)return $text;
        if($limit===1)return '…';
        $cut=mb_substr($text,0,$limit-1);
        while($units($cut)>$limit-1)$cut=mb_substr($cut,0,-1);
        // Prefer a complete nearby line or word, retaining the visible list structure.
        if(preg_match('/^(.{1,})\s+\S*$/us',$cut,$matches)&&$units($matches[1])>=(int)($limit*0.75))$cut=$matches[1];
        return rtrim($cut)."…";
    }
}
