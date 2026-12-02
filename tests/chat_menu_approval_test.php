<?php

// php tests/chat_menu_approval_test.php — which customer replies count as «موافق على الطلب» for automatic sending.
require dirname(__DIR__) . '/app/Services/Dashboard/WhatsAppOrderWorkflow.php';

use App\Services\Dashboard\WhatsAppOrderWorkflow as Workflow;

$checks = 0;
function approvalExpect(?string $text, bool $expected): void
{
    global $checks;
    $checks++;
    if (Workflow::chatMenuApprovalText($text) !== $expected) {
        throw new RuntimeException('FAILED: '.var_export($text, true).' should '.($expected ? '' : 'not ').'approve');
    }
}

foreach (['موافق على الطلب', 'موافق علي الطلب', 'موافق على الطلب.', 'موافق', 'موافقة', 'تمام موافق', 'أنا موافق',
    'موافق على الأوردر', 'موافق على الطلب 👍', 'مُوافِق', 'تمام', 'كله تمام', 'كل شيء تمام', 'OK موافق'] as $yes) approvalExpect($yes, true);

foreach ([null, '', 'مش موافق', 'موافق بس غير العنوان', 'ممكن أغير الفرع؟', 'لا', 'تمام بس زود كيلو', 'هو التوصيل بكام؟',
    'الغي الطلب', str_repeat('موافق ', 30)] as $no) approvalExpect($no, false);

echo "chat menu approval: {$checks} checks passed\n";
