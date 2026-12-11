<?php
namespace App\Models;

class ProjectRepository extends PgRepository
{
    protected string $table = 'projects';
    protected string $columns = 'id, title, description';
}