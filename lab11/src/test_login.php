<?php
$url = 'http://localhost:8000/api/auth/login';
$data = json_encode(['email' => 'anna@example.com', 'password' => '123456']);

$ch = curl_init($url);
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_POST, true);
curl_setopt($ch, CURLOPT_POSTFIELDS, $data);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Content-Type: application/json']);

$response = curl_exec($ch);
curl_close($ch);

echo "Ответ сервера:\n";
echo $response . "\n";

// Проверка токена (используем токен из ответа сервера!)
$responseData = json_decode($response, true);
$token = $responseData['token']; // Берем токен из ответа

$ch = curl_init('http://localhost:8000/api/tasks');
curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
curl_setopt($ch, CURLOPT_HTTPHEADER, ['Authorization: Bearer ' . $token]);
$response = curl_exec($ch);
$status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
curl_close($ch);

echo "\nПроверка токена:\n";
echo "Код ответа: $status\n";
echo "Ответ: $response\n";