<?php
// test_telegram.php

// يجب استبدال هذا بالتوكن الخاص بك
$bot_token = '8407127939:AAHSNpIEJ6RXtGs8ntZyjvnJg4Zk-e2D3-U';
// يجب استبدال هذا بالـ Chat ID الذي حصلت عليه
$chat_id = '109473460'; 
$message = "تم إرسال رسالة تجريبية بنجاح من نظام السكرتير الذكي!";

$url = "https://api.telegram.org/bot" . $bot_token . "/sendMessage";

$ch = curl_init();
curl_setopt($ch, CURLOPT_URL, $url);
curl_setopt($ch, CURLOPT_POST, 1);
curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query([
    'chat_id' => $chat_id,
    'text' => $message,
]));
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);

$server_output = curl_exec($ch);
$curl_error = curl_error($ch);

curl_close($ch);

if($curl_error) {
    echo "حدث خطأ في cURL: " . htmlspecialchars($curl_error);
} else {
    echo "نتيجة إرسال الرسالة من تيليجرام: " . htmlspecialchars($server_output);
}
?>