# Dot-source this in every PowerShell window: . .\bin\env-lab16.ps1
$env:DB_PORT = "5435"
$env:REDIS_PORT = "6382"
$env:OPENSEARCH_PORT = "9202"
$env:CLICKHOUSE_PORT = "8125"
$env:GRAFANA_PORT = "3002"
$env:SEARCH_ENABLED = "1"
$env:CLICKHOUSE_ENABLED = "1"
$env:AI_MODE = "mock"
$env:APP_DEBUG = "1"
$env:LAB16_BASELINE = "0"
Remove-Item Env:PHP_CLI_SERVER_WORKERS -ErrorAction SilentlyContinue
