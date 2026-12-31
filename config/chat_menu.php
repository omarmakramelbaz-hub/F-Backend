<?php

// «إرسال المنيو»: the personal menu link sent in WhatsApp/Messenger/Instagram chats.
return [
    // The user that sends the menu message by itself (chat-menu:auto-send).
    'auto_actor_id' => (int) env('CHAT_MENU_AUTO_ACTOR_ID', 1),
    // The menu goes out by itself again only after this long with no menu link and no reply from us in the chat
    // (so 2 hours after an order's confirmation, the customer's next text gets the menu).
    'auto_send_gap_minutes' => (int) env('CHAT_MENU_AUTO_SEND_GAP_MINUTES', 120),

    // Automatic sending to the branch (chat-menu:dispatch-orders): after the customer's «موافق على الطلب»,
    // the order goes to the branch with no employee. Anything unsure stays for the employee, as before.
    'auto_dispatch' => [
        'whatsapp' => (bool) env('CHAT_MENU_AUTO_DISPATCH_WHATSAPP', false),
        'messenger' => (bool) env('CHAT_MENU_AUTO_DISPATCH_MESSENGER', false),
        'instagram' => (bool) env('CHAT_MENU_AUTO_DISPATCH_INSTAGRAM', false),
    ],
    // Whose name the ticket carries; empty = the employee who sent the menu link.
    'dispatch_actor_id' => env('CHAT_MENU_DISPATCH_ACTOR_ID') ? (int) env('CHAT_MENU_DISPATCH_ACTOR_ID') : null,
    // The menu page refuses a delivery point farther than this from the chosen branch (straight line).
    'max_distance_km' => (float) env('CHAT_MENU_MAX_DISTANCE_KM', 40),
    // A second order on the same phone within this many minutes waits for the employee.
    'duplicate_minutes' => (int) env('CHAT_MENU_DUPLICATE_MINUTES', 120),
    // The order's summary must reach the chat within this many minutes of the customer's confirmation, or the employee takes it.
    'summary_wait_minutes' => (int) env('CHAT_MENU_SUMMARY_WAIT_MINUTES', 15),

    // The prices inside the menu message. The numbers come from these branches' live menu; the online stores sell at
    // their own higher prices, so the message names the branches it speaks for. The whole message must stay within
    // 640 characters (Messenger's limit).
    'message_prices' => [
        'enabled' => (bool) env('CHAT_MENU_MESSAGE_PRICES', true),
        'branches' => [363, 94, 307, 301],
        'title' => 'بعض أسعار المنتجات',
        'places' => 'فروع نبروه والمنصورة والمحلة وشبرا الخيمة',
        'note' => "📍 *لباقي الأسعار والفروع*\nيرجى الضغط على «اطلب من المنيو»",
        'lines' => [
            'كيلو فسيخ نبروه (سمكتين)' => ['فسيخ نبروه 2 قطعه', 'فسيخ نبروه سمكتين'],
            'كيلو فسيخ دسوق (3 سمكات)' => ['فسيخ دسوق 3 قطعه', 'فسيخ دسوق 3 سمكات'],
            'كيلو رنجة' => ['رنجه هيرنج'],
            'كيلو سردين' => ['سردين'],
            'علبة بطارخ 400 جم' => ['علبة بطارخ ورن 400 جرام', 'علبة بطاخ رنجه وزن400جرام', 'علبة بطارخ رنجه 400 جرام'],
            'ساندوتش فسيخ' => ['ساندوتش فسيخ دسوق مظبوط', 'ساندوتش فسيخ دسوق نبروه مظبوط'],
        ],
    ],
];
