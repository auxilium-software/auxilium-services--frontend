<?php

namespace Auxilium\Utilities;

use DateTimeInterface;
use HTMLPurifier;
use HTMLPurifier_Config;
use ZBateson\MailMimeParser\Header\AddressHeader;
use ZBateson\MailMimeParser\Header\DateHeader;
use ZBateson\MailMimeParser\IMessage;
use ZBateson\MailMimeParser\MailMimeParser;
use ZBateson\MailMimeParser\Message\IMessagePart;

final class EmailParsingUtilities
{
    public static function IsEmailFile(?string $contentType, ?string $filename): bool
    {
        $contentType = strtolower(trim(explode(';', $contentType ?? '')[0]));

        if ($contentType === 'message/rfc822')
        {
            return true;
        }

        return str_ends_with(strtolower($filename ?? ''), '.eml');
    }

    public static function Parse(string $raw): IMessage
    {
        return (new MailMimeParser())->parse($raw, false);
    }

    public static function ToDisplayArray(IMessage $message): array
    {
        $date = $message->getHeader('Date');
        $dateTime = $date instanceof DateHeader ? $date->getDateTime() : null;

        $html = $message->getHtmlContent();
        $text = $message->getTextContent();

        if (($text === null || trim($text) === '') && $html !== null)
        {
            $text = self::htmlToText($html);
        }

        $attachments = [];
        foreach ($message->getAllAttachmentParts() as $index => $part)
        {
            $attachments[] = [
                'index'       => $index,
                'filename'    => self::attachmentFilename($part, $index),
                'contentType' => $part->getContentType('application/octet-stream'),
                'size'        => self::partSize($part),
            ];
        }

        return [
            'subject'     => $message->getSubject(),
            'from'        => self::addresses($message, 'From'),
            'to'          => self::addresses($message, 'To'),
            'cc'          => self::addresses($message, 'Cc'),
            'date'        => $dateTime?->format(DateTimeInterface::ATOM),
            'text'        => $text !== null ? trim(str_replace("\r\n", "\n", $text)) : '',
            'html'        => $html !== null ? self::sanitiseHtml($html) : null,
            'attachments' => $attachments,
        ];
    }

    public static function GetAttachment(IMessage $message, int $index): ?array
    {
        $part = $message->getAttachmentPart($index);

        if ($part === null)
        {
            return null;
        }

        return [
            'filename'    => self::attachmentFilename($part, $index),
            'contentType' => $part->getContentType('application/octet-stream'),
            'content'     => $part->getBinaryContentStream()?->getContents() ?? '',
        ];
    }

    private static function addresses(IMessage $message, string $headerName): array
    {
        $header = $message->getHeader($headerName);

        if (!$header instanceof AddressHeader)
        {
            return [];
        }

        $addresses = [];
        foreach ($header->getAddresses() as $address)
        {
            $addresses[] = [
                'name'    => $address->getName() !== '' ? $address->getName() : null,
                'address' => $address->getEmail(),
            ];
        }

        return $addresses;
    }

    private static function attachmentFilename(IMessagePart $part, int $index): string
    {
        $filename = $part->getFilename();

        if ($filename !== null && trim($filename) !== '')
        {
            return basename(str_replace('\\', '/', $filename));
        }

        return $part->getContentType() === 'message/rfc822'
            ? 'attached-email-' . ($index + 1) . '.eml'
            : 'attachment-' . ($index + 1);
    }

    private static function partSize(IMessagePart $part): ?int
    {
        $stream = $part->getBinaryContentStream();

        if ($stream === null)
        {
            return null;
        }

        return $stream->getSize() ?? strlen($stream->getContents());
    }

    private static function htmlToText(string $html): string
    {
        $html = preg_replace('#<(br|/p|/div|/tr|/li|/h[1-6])\b[^>]*>#i', "\n", $html) ?? $html;
        $html = preg_replace('#<(style|script|head)\b.*?</\1>#is', '', $html) ?? $html;

        $text = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        return trim(preg_replace("/\n{3,}/", "\n\n", preg_replace('/[ \t]+/', ' ', $text)));
    }

    private static function sanitiseHtml(string $html): string
    {
        $config = HTMLPurifier_Config::createDefault();
        $config->set('Cache.DefinitionImpl', null);
        $config->set('URI.DisableExternalResources', true);
        $config->set('HTML.TargetBlank', true);
        $config->set('Attr.AllowedFrameTargets', ['_blank']);

        return (new HTMLPurifier($config))->purify($html);
    }
}
