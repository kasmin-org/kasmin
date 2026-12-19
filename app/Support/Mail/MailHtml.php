<?php

namespace App\Support\Mail;

use Illuminate\Support\HtmlString;

/**
 * The building blocks of every mail (N11, 30): the button, the box with a code, a list of facts. Mail programs show only a part
 * of HTML and CSS, the classic Outlook (which draws mails with Word) the smallest one: no padding on links, no rounded corners,
 * no widths of div, and a visited link in violet. So everything with a background or a width is a table cell with the old
 * attributes (bgcolor, width), and the colour of a button stands on the text itself. The frame around them: <x-mail.frame>.
 *
 * Texts and addresses are escaped here; what is escaped already (a link of a template) stays as it is. The mark "data-buttons"
 * lets the editor turn a button back into its link (TemplateHtml::toEditor()).
 */
final class MailHtml
{
    public const string FONT = "-apple-system,'Segoe UI',Roboto,Helvetica,Arial,sans-serif";

    /** The neutral colours of the interface: text, grey text, lines, ground. */
    public const string INK = '#18241a';

    public const string MUTED = '#4d5a4f';

    public const string LINE = '#d5dad5';

    public const string GROUND = '#f4f5f4';

    /** A button in the colour of the organisation, black or white text – whichever is easier to read on it. */
    public static function button(string $url, string $label, ?string $colour = null): HtmlString
    {
        return self::buttons([['url' => $url, 'label' => $label]], $colour);
    }

    /**
     * Buttons next to each other; "quiet" ones (e.g. "Decline" next to "Approve") are white with a frame.
     *
     * @param  list<array{url: string, label: string, quiet?: bool}>  $buttons
     */
    public static function buttons(array $buttons, ?string $colour = null): HtmlString
    {
        $colour ??= Composer::colour();
        $cells = [];
        foreach ($buttons as $button) {
            $quiet = $button['quiet'] ?? false;
            [$ground, $text, $line] = $quiet ? ['#ffffff', self::INK, '#6f7a70'] : [$colour, TemplateHtml::textOn($colour), $colour];
            $cells[] = '<td align="center" bgcolor="'.$ground.'" style="background-color:'.$ground.';border:1px solid '.$line.';border-radius:8px;mso-padding-alt:11px 20px;">'
                .'<a href="'.self::escape($button['url']).'" style="display:inline-block;padding:11px 20px;font-family:'.self::FONT.';font-size:16px;line-height:22px;font-weight:600;color:'.$text.';text-decoration:none;border-radius:8px;">'
                .'<span style="color:'.$text.';">'.self::escape($button['label']).'</span></a></td>';
        }

        return new HtmlString('<table role="presentation" data-buttons cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 18px;border-collapse:separate;"><tr>'
            .implode('<td width="10" style="width:10px;font-size:1px;line-height:1px;">&nbsp;</td>', $cells).'</tr></table>');
    }

    /** The box with a one-time code; people copy or read it, so it is large and can be marked with one click. */
    public static function code(string $label, string $code): HtmlString
    {
        return new HtmlString('<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 18px;"><tr>'
            .'<td data-login-code align="center" bgcolor="'.self::GROUND.'" class="k-ground" style="background-color:'.self::GROUND.';border:1px solid '.self::LINE.';padding:14px;">'
            .'<div class="k-muted" style="font-family:'.self::FONT.';font-size:14px;line-height:20px;color:'.self::MUTED.';">'.self::escape($label).'</div>'
            .'<div class="k-ink" style="font-family:Consolas,Menlo,\'Liberation Mono\',monospace;font-size:28px;line-height:38px;font-weight:700;letter-spacing:4px;color:'.self::INK.';user-select:all;-webkit-user-select:all;">'.self::escape($code).'</div>'
            .'</td></tr></table>');
    }

    /** Small grey text below the important part: how long a link is valid, why somebody gets the mail. */
    public static function note(string $text): HtmlString
    {
        return new HtmlString('<p class="k-muted" style="margin:0 0 14px;font-size:14px;line-height:20px;color:'.self::MUTED.';">'.nl2br(self::escape($text)).'</p>');
    }

    /** The address of a button as text, for a mail program that does not show the button. */
    public static function address(string $hint, string $url): HtmlString
    {
        $url = self::escape($url);

        return new HtmlString('<p class="k-muted" style="margin:0;font-size:14px;line-height:20px;color:'.self::MUTED.';">'.self::escape($hint).'<br>'
            .'<a href="'.$url.'" class="k-muted" style="color:'.self::MUTED.';word-break:break-all;">'.$url.'</a></p>');
    }

    private static function escape(string $text): string
    {
        return e($text, false);
    }
}
