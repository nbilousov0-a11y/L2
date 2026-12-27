<?php
// tests/docs-check.php — проверка документации проекта (лабораторная работа №16).
//
// Код можно проверить тестами, а документацию нельзя... но её готовность проверить можно: файлы на месте, в них нет «заглушек» TODO,
// есть обязательные разделы и таблицы, на схеме упомянуты все компоненты. Это не оценка качества текста (его читает человек),
// а страховка от забытых мест.
//
//     php tests/docs-check.php                      # документация лежит в папке docs рядом с папкой src, а README.md рядом с docs
//     php tests/docs-check.php --docs=../docs       # другая папка (README.md ищется на уровень выше)
// Код завершения 0 — все проверки прошли, 1 — есть ошибки.

declare(strict_types=1);

$root = dirname(__DIR__);
$docs = rtrim(dirname($root) . '/docs', '/');
foreach ($argv as $a) {
    if (str_starts_with($a, '--docs=')) {
        $docs = rtrim(substr($a, 7), '/');
        $docs = str_starts_with($docs, '/') || preg_match('#^[A-Za-z]:[\\\\/]#', $docs) ? $docs : $root . '/' . $docs;
    }
}
$readme = dirname($docs) . '/README.md';

$passed = 0;
$failed = 0;

function check(string $name, bool $ok, string $details = ''): void
{
    global $passed, $failed;
    if ($ok) {
        $passed++;
        echo "  \033[32mPASS\033[0m  $name\n";
    } else {
        $failed++;
        echo "  \033[31mFAIL\033[0m  $name" . ($details !== '' ? "  ($details)" : '') . "\n";
    }
}

// Текст файла или null, если файла нет
function text(string $path): ?string
{
    return is_file($path) ? (string) file_get_contents($path) : null;
}

// Каких слов нет в тексте (без учёта регистра): список недостающих
function missing(string $text, array $words): array
{
    return array_values(array_filter($words, fn(string $w): bool => !preg_match('/' . $w . '/iu', $text)));
}

// Остались ли в тексте заглушки «TODO» из заготовки
function hasPlaceholders(string $text): bool
{
    return str_contains($text, 'TODO') || str_contains($text, 'ЗАПОЛНИТЕ');
}

echo "Документация: $docs\n";

$arch=text($docs.'/architecture.md')??'';
$test=text($docs.'/testing.md')??'';
$demo=text($docs.'/demo.md')??'';
$changes=text($docs.'/changes.md')??'';
$report=text($readme)??'';
echo "\n38. Архитектура\n";
check('схема, описание и компоненты', mb_strlen($arch)>=1200 && !hasPlaceholders($arch)
    && str_contains($arch,'../images/architecture.png') && is_file(dirname($docs).'/images/architecture.png')
    && missing($arch,['REST API','PostgreSQL','Redis','воркер','OpenSearch','ClickHouse','Grafana','AI','журнал'])===[]);
echo "\n39. Результаты тестирования\n";
$rows=preg_match_all('/^\|\s*\d+\s*\|/m',$test);
check('фактическая таблица результатов и итог run-all', $rows>=12 && !hasPlaceholders($test)
    && !preg_match('/\|\s*не проверено\s*\|/iu',$test)
    && preg_match('/Всего:\s*\d+ прошло,\s*\d+ не прошло/u',$test)===1);
echo "\n40. Демонстрация\n";
check('план по минутам, архитектура, запасной план', mb_strlen($demo)>=1200 && !hasPlaceholders($demo)
    && missing($demo,['Назначение системы','Архитектура','Сценарий демонстрации','Запасной план','Вопросы для защиты'])===[]);
echo "\n41. Оптимизация\n";
check('сравнение до и после с фактическими числами', preg_match_all('/^\|\s*\d+\s*\|/m',$changes)>=5
    && !hasPlaceholders($changes) && !preg_match('/\|\s*не измерено\s*\|/iu',$changes)
    && str_contains($changes,'p95'));
echo "\n42. Итоговый отчёт\n";
check('обязательные разделы README и чек-лист', !hasPlaceholders($report)
    && missing($report,['Цель работы','Описание системы','Перечень функций','Запуск с чистого клона','Комплексное тестирование','Оптимизация','Демонстрация','Заключение','Чек-лист'])===[]
    && preg_match_all('/^- \[x\]/m',$report)>=8);
echo "\nИтого: $passed прошло, $failed не прошло\n";
exit($failed===0?0:1);
