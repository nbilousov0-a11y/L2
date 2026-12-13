<?php
declare(strict_types=1);
namespace App\Controllers\Api;
use App\Core\Database;
use App\Core\Events;
final class TravelApiController {
    private function db(): \PDO { return Database::connection(); }
    private function manager(): void { require_role('manager'); }
    private function event(string $type, array $row): void {
        Events::log($type, $type, ['entity_type'=>str_starts_with($type,'booking')?'booking':'offer', 'entity_id'=>$row['id'], 'details'=>['destination'=>$row['destination'] ?? '', 'offer_id'=>$row['offer_id'] ?? $row['id']]]);
    }
    public function offers(): void {
        $q=trim((string)($_GET['q'] ?? ''));
        $s=$this->db()->prepare('SELECT * FROM offers WHERE title ILIKE ? OR destination ILIKE ? ORDER BY id'); $s->execute(['%'.$q.'%','%'.$q.'%']); $rows=$s->fetchAll();
        if($q!=='') Events::log('offer_search','Поиск тура',['details'=>['q'=>$q,'found'=>count($rows)]]);
        json_response($rows);
    }
    public function show(string $id): void {
        $s=$this->db()->prepare('SELECT * FROM offers WHERE id=?'); $s->execute([(int)$id]); $r=$s->fetch(); if(!$r) json_error('Предложение не найдено',404);
        $this->event('offer_view',$r); json_response($r);
    }
    public function save(?string $id=null): void {
        $this->manager(); $d=json_input(); $title=trim((string)($d['title']??'')); $dest=trim((string)($d['destination']??'')); $date=(string)($d['departure_date']??''); $price=filter_var($d['price']??null,FILTER_VALIDATE_INT); $dt=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);
        if(!$title||!$dest||!$dt||$dt->format('Y-m-d')!==$date||$price===false||$price<1) json_error('Проверьте название, направление, дату и цену',422);
        $sql=$id===null?'INSERT INTO offers(title,destination,departure_date,price) VALUES (?,?,?,?) RETURNING *':'UPDATE offers SET title=?,destination=?,departure_date=?,price=? WHERE id=? RETURNING *';
        $args=[$title,$dest,$date,$price]; if($id!==null)$args[]=(int)$id; $s=$this->db()->prepare($sql);$s->execute($args);$r=$s->fetch();if(!$r)json_error('Предложение не найдено',404);$this->event($id===null?'offer_created':'offer_updated',$r);json_response($r,$id===null?201:200);
    }
    public function bookings(): void {
        $u=current_user();$sql='SELECT b.*,o.title,o.destination,o.departure_date,o.price FROM bookings b JOIN offers o ON o.id=b.offer_id';$s=$this->db()->prepare($sql.($u['role']==='manager'?'':' WHERE b.user_id=?').' ORDER BY b.id DESC');$s->execute($u['role']==='manager'?[]:[$u['id']]);json_response($s->fetchAll());
    }
    public function book(): void {
        $u=current_user(); if($u['role']==='manager')json_error('Бронирование доступно клиенту',403);$d=json_input();$id=(int)($d['offer_id']??0);
        $s=$this->db()->prepare('SELECT * FROM offers WHERE id=? AND departure_date>=CURRENT_DATE');$s->execute([$id]);$o=$s->fetch();if(!$o)json_error('Поездка недоступна',404);
        $s=$this->db()->prepare('INSERT INTO bookings(user_id,offer_id) VALUES (?,?) RETURNING *');$s->execute([$u['id'],$id]);$r=$s->fetch();$r['destination']=$o['destination'];$this->event('booking_created',$r);json_response($r,201);
    }
    public function status(string $id): void {
        $this->manager();$d=json_input();$status=$d['status']??'';if(!in_array($status,['confirmed','cancelled'],true))json_error('Недопустимый статус',422);
        $s=$this->db()->prepare("UPDATE bookings SET status=? WHERE id=? AND status='pending' RETURNING *");$s->execute([$status,(int)$id]);$r=$s->fetch();if(!$r)json_error('Заявка отсутствует или уже обработана',409);$s=$this->db()->prepare('SELECT destination FROM offers WHERE id=?');$s->execute([$r['offer_id']]);$r['destination']=$s->fetchColumn();$this->event('booking_'.$status,$r);json_response($r);
    }
}
