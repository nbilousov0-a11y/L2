<?php
declare(strict_types=1);

namespace App\Controllers\Api;

use App\Ai\{AiException, AiFeatures, AiGuard, AiService, TravelFeatures};
use App\Core\Events;
use App\Jobs\Jobs;
use App\Models\{TravelRepository, AiJobRepository};

final class TravelApiController
{
    private TravelRepository $repo;
    public function __construct() { $this->repo = new TravelRepository(); }

    public function offers(): void { json_response($this->repo->offers()); }

    public function viewOffer(string $id): void
    {
        $o = $this->repo->offer((int)$id);
        if (!$o) { json_error('Предложение не найдено', 404); }
        Events::log('offer_view', 'Просмотр предложения', ['entity_type'=>'offer','entity_id'=>(int)$id,'details'=>['destination'=>$o['destination']]]);
        json_response($o);
    }

    private function offerData(): array
    {
        $data = json_input();
        $errors = [];
        $out = [];
        foreach (['title'=>200,'destination'=>150,'description'=>2000] as $key=>$max) {
            $value = $data[$key] ?? '';
            $out[$key] = is_string($value) ? trim($value) : '';
            if (mb_strlen($out[$key]) > $max || ($key !== 'description' && mb_strlen($out[$key]) < 3)) {
                $errors[$key] = 'Проверьте длину поля';
            }
        }
        foreach (['start_date','end_date'] as $key) {
            $value = $data[$key] ?? '';
            $date = is_string($value) ? \DateTimeImmutable::createFromFormat('!Y-m-d', $value) : false;
            if (!$date || $date->format('Y-m-d') !== $value) { $errors[$key] = 'Дата в формате ГГГГ-ММ-ДД'; }
            $out[$key] = $value;
        }
        if (!isset($errors['start_date']) && !isset($errors['end_date']) && $out['end_date'] < $out['start_date']) {
            $errors['end_date'] = 'Дата окончания раньше начала';
        }
        $price = $data['price'] ?? null;
        if (!is_numeric($price) || $price < 0 || $price > 9999999999) { $errors['price'] = 'Некорректная цена'; }
        $out['price'] = $price;
        if ($errors) { json_error('Ошибка проверки данных', 422, $errors); }
        return $out;
    }

    public function createOffer(): void
    {
        require_role('manager');
        $offer = $this->repo->saveOffer($this->offerData());
        Events::log('offer_created', 'Создано предложение', ['entity_type'=>'offer','entity_id'=>$offer['id']]);
        header('Location: /api/travel/offers/' . $offer['id']);
        json_response($offer, 201);
    }

    public function updateOffer(string $id): void
    {
        require_role('manager');
        $offer = $this->repo->saveOffer($this->offerData(), (int)$id);
        if (!$offer) { json_error('Предложение не найдено',404); }
        Events::log('offer_updated', 'Изменено предложение', ['entity_type'=>'offer','entity_id'=>(int)$id]);
        json_response($offer);
    }

    public function bookings(): void
    {
        $u = require_auth();
        $userId = $u['role'] === 'manager' ? null : (int)$u['id'];
        $limit = min(500, max(1, (int)($_GET['limit'] ?? 100)));
        $offset = max(0, (int)($_GET['offset'] ?? 0));
        header('X-Total-Count: ' . $this->repo->countBookings($userId));
        json_response($this->repo->bookings($userId, $limit, $offset));
    }

    private function ownBooking(int $id): array
    {
        $u = require_auth();
        $b = $this->repo->booking($id);
        if (!$b) { json_error('Заявка не найдена',404); }
        if ($u['role'] !== 'manager' && (int)$b['user_id'] !== (int)$u['id']) { json_error('Недостаточно прав',403); }
        return $b;
    }

    public function createBooking(): void
    {
        $u = require_auth();
        if ($u['role'] === 'manager') { json_error('Бронирование оформляет клиент',403); }
        $data = json_input();
        $offerId = filter_var($data['offer_id'] ?? null,FILTER_VALIDATE_INT);
        $people = filter_var($data['people'] ?? null,FILTER_VALIDATE_INT);
        $note = $data['note'] ?? '';
        if (!$offerId || !$people || $people < 1 || $people > 20 || !is_string($note) || mb_strlen($note)>500) {
            json_error('Укажите предложение, количество туристов (1–20) и комментарий до 500 символов',422);
        }
        $offer = $this->repo->offer($offerId);
        if (!$offer) { json_error('Предложение не найдено',404); }
        if ($offer['start_date'] < date('Y-m-d')) { json_error('Поездка уже началась',409); }
        $booking = $this->repo->createBooking((int)$u['id'],$offerId,$people,trim($note));
        Events::log('booking_created', 'Создана заявка', ['entity_type'=>'booking','entity_id'=>$booking['id']]);
        json_response($booking,201);
    }

    public function changeStatus(string $id): void
    {
        require_role('manager');
        $status = json_input()['status'] ?? '';
        if (!in_array($status,['confirmed','cancelled'],true)) { json_error('Некорректный статус',422); }
        $this->ownBooking((int)$id);
        $b = $this->repo->changeStatus((int)$id,$status);
        if (!$b) { json_error('Заявка уже обработана',409); }
        Events::log('booking_' . $status,'Изменён статус заявки',['entity_type'=>'booking','entity_id'=>(int)$id]);
        json_response($b);
    }

    private function ai(string $feature, array $prompt, array $options=[]): array
    {
        try {
            $answer = AiService::ask($feature,$prompt,$options);
        } catch (AiException $e) {
            if ($e->getCode() === 429) {
                header('Retry-After: ' . max(1,(int)$e->retryAfter));
                json_error('Слишком много запросов к AI',429);
            }
            json_error('AI-сервис недоступен или вернул неверный ответ',502);
        }
        header('X-AI-Cache: ' . ($answer['cached'] ? 'HIT' : AiService::$lastCache));
        header('X-AI-Model: ' . $answer['model']);
        return $answer;
    }

    public function summary(string $id): void
    {
        $b = $this->ownBooking((int)$id);
        $a = $this->ai('travel_booking',TravelFeatures::bookingPrompt($b),['entity_type'=>'booking','entity_id'=>(int)$id]);
        json_response(['summary'=>$a['text'],'cached'=>$a['cached'],'model'=>$a['model']]);
    }

    public function classify(string $id): void
    {
        require_role('manager');
        $b = $this->ownBooking((int)$id);
        $a = $this->ai('classify',TravelFeatures::classifyPrompt($b),['entity_type'=>'booking','entity_id'=>(int)$id]);
        try { $parsed = AiFeatures::parseClassification($a['text']); }
        catch (AiException $e) { json_error('AI вернул неверный формат',502); }
        json_response($parsed + ['cached'=>$a['cached'],'model'=>$a['model']]);
    }

    public function describe(): void
    {
        require_role('manager');
        $in = json_input();
        $title = $in['title'] ?? ''; $dest = $in['destination'] ?? '';
        if (!is_string($title) || !is_string($dest) || mb_strlen(trim($title))<3 || mb_strlen($title)>200 || mb_strlen(trim($dest))<3 || mb_strlen($dest)>150) {
            json_error('Введите название и направление',422);
        }
        $a = $this->ai('travel_describe',TravelFeatures::describePrompt($title,$dest));
        json_response(['description'=>$a['text'],'cached'=>$a['cached'],'model'=>$a['model']]);
    }

    public function ask(): void
    {
        $q = json_input()['question'] ?? '';
        if (!is_string($q) || mb_strlen(trim($q))<3 || mb_strlen($q)>300) { json_error('Вопрос — от 3 до 300 символов',422); }
        $offers = TravelFeatures::retrieve($q);
        Events::log('offer_search', 'Поиск предложений помощником', ['details'=>['found'=>count($offers)]]);
        $a = $this->ai('travel_ask',TravelFeatures::askPrompt($q,$offers));
        json_response(['answer'=>$a['text'],'sources'=>array_map(fn($o)=>['id'=>$o['id'],'title'=>$o['title']],$offers),
            'cached'=>$a['cached'],'model'=>$a['model']]);
    }

    public function offerSummary(string $id): void
    {
        $u = require_role('manager');
        if (!$this->repo->offer((int)$id)) { json_error('Предложение не найдено',404); }
        $jobs = new AiJobRepository();
        $job = $jobs->create((int)$u['id'],'travel_summary',(int)$id);
        if (Jobs::dispatch('ai_summary',['job_id'=>$job['id']]) === null) {
            $jobs->markFailed((int)$job['id'],'Очередь недоступна');
            json_error('Очередь недоступна',503);
        }
        header('Location: /api/ai/jobs/' . $job['id']);
        json_response($jobs->find((int)$job['id']),202);
    }
}
