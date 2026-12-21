# Changelog

Формат: Keep a Changelog. Версии — теги gitproject (0.1.x).

## [не выпущено]

### Исправлено
- Legacy-юнит `gitproject-workspace.service` (0.0.0.0:8000) перехватывал порт
  у нового `gitproject.service`. `install.sh` останавливает и отключает
  legacy-юнит, освобождает порты 8000/8080/8081 перед запуском; новый юнит
  слушает 127.0.0.1:8000 (issue #14).
- `bin/lib/git-credential-multi.sh`: ошибка `[: слишком много аргументов`
  (строка 49). Сравнение пути переведено с `[ ... == *gitproject* ]`
  на `[[ ... == *gitproject* ]]` (issue #14).
- `doc/git-credential-multi.md`: убрана рекомендация симлинка
  `~/Имя/gitproject → ~/gitproject` (issue #14).

- RedOS: dnf-шаги установки PHP 8.3 завершаются по таймауту с понятной ошибкой
  (имя шага, код возврата, хвост лога /tmp/gitproject-dnf-install.log и
  /var/log/dnf.log) вместо молчаливого `|| true` (issue #13).
### Связанные задачи
- issue #13: RedOS — `install.sh` не устанавливает PHP 8.3 автоматически
  (php83-release, зависание dnf, порядок sudo/timeout). Отслеживается отдельно.
