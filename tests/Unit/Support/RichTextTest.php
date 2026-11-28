<?php

use App\Support\Html\RichText;

/*
 * Event texts are typed into plain text boxes; RichText::fromText turns
 * their blank lines, headings and lists into HTML for the public page.
 */

it('turns a pasted event description into paragraphs, headings and lists', function () {
    $text = "Digital Robotics Battle (DRB) is a head-to-head robot combat competition.\r\n\r\n"
        ."WHO CAN JOIN\r\n"
        ."- Junior: ages 10–15 (signed parental consent required)\r\n"
        ."- Teams of 4–6 competitors\r\n\r\n"
        ."REGISTRATION\n"
        ."1. Attend the workshops.\n"
        ."2. Pass the technical inspection.\n\n"
        .'Please download the attached rulebook.';

    expect(RichText::fromText($text))->toBe(
        '<p>Digital Robotics Battle (DRB) is a head-to-head robot combat competition.</p>'
        .'<h3>WHO CAN JOIN</h3>'
        .'<ul><li><strong>Junior</strong>: ages 10–15 (signed parental consent required)</li><li>Teams of 4–6 competitors</li></ul>'
        .'<h3>REGISTRATION</h3>'
        .'<ol><li>Attend the workshops.</li><li>Pass the technical inspection.</li></ol>'
        .'<p>Please download the attached rulebook.</p>'
    );
});

it('reads Arabic headings and lists the same way', function () {
    $text = "من يحق له المشاركة\n- الفئة الصغيرة: من 10 إلى 17 سنة\n- الفئة الكبيرة: من 18 إلى 25 سنة";

    expect(RichText::fromText($text))->toBe(
        '<h3>من يحق له المشاركة</h3><ul><li><strong>الفئة الصغيرة</strong>: من 10 إلى 17 سنة</li><li><strong>الفئة الكبيرة</strong>: من 18 إلى 25 سنة</li></ul>'
    );
});

it('keeps line breaks inside a paragraph and escapes markup typed as text', function () {
    expect(RichText::fromText("Venue: Tripoli Hall.\nDoors open at 9.\n\n<script>alert(1)</script> & more."))
        ->toBe('<p>Venue: Tripoli Hall.<br />Doors open at 9.</p><p>&lt;script&gt;alert(1)&lt;/script&gt; &amp; more.</p>');
});

it('only cleans text that is already HTML', function () {
    expect(RichText::fromText('<p>Hello <strong>there</strong></p><script>x</script>'))->toBe('<p>Hello <strong>there</strong></p>')
        ->and(RichText::fromText("  \n "))->toBeNull();
});
