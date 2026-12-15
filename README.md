# GitProject Workspace Hub
> Централизованный хаб для управления, проксирования и изоляции проектов Git.

![PHP](https://badge.containerapps.ru/PHP-8.3-blue-php)
![Git](https://badge.containerapps.ru/Git-2.30%2B-orange)
![License](https://badge.containerapps.ru/License-Apache%202.0-green)

![GitProject](https://badge.containerapps.ru/GitProject-v0.1.18-green?style=plastic)

**Владелец:** ![channel](https://badge.containerapps.ru/channel-sokol491-blue-vk?style=plastic&labelColor=black)

## 📌 О проекте
Универсальная оболочка-хаб для работы с репозиториями на нескольких Git-хостах. Поддерживает российские и международные платформы, включая GitVerse, GitFlic, SourceCraft, Mos.hub, GitHub, GitLab и другие.

В экосистему входят:
- **GitProject** (этот хаб) — управление проектами, маркетплейс, синхронизация.
- **GitStore** — каталог приложений из git-репозиториев (ставится автоматически).
- **GitID** — единая авторизация (OAuth 2.1 + PKCE) для GitStore, хаба и приложений (ставится автоматически).

## 🚀 Быстрый старт

**Требования:** Linux с systemd, доступ в интернет, `sudo`.
Всё остальное (PHP 8.3+, nginx, composer, git, openssl) установщик поставит сам.

**Основной репозиторий:** 🇷🇺 [GitVerse](https://gitverse.ru/Sokol491/gitproject)

### 1. Клонирование хаба (из GitVerse)
~~~bash
git clone https://gitverse.ru/Sokol491/gitproject.git ~/gitproject
bash ~/gitproject/install.sh
~~~

`install.sh` сам:
- поставит PHP 8.3+ (с расширениями `pdo_sqlite`, `mbstring`, `openssl`), nginx, composer, git;
- остановит Apache, если он занимает порт 80;
- склонирует в `~/gitproject/` **gitstore** и **gitid**;
- выполнит `composer install` для GitID;
- настроит Nginx на 80/443 с самоподписанным сертификатом (проксирует `/hub/`, `/store/`, `/gitid/`, `/api/`, `/assets/`);
- создаст systemd-службы `gitproject.service`, `gitstore.service`, `gitid.service` (слушают `127.0.0.1`);
- создаст `.env` для GitID и GitStore, зарегистрирует клиента `GitStore` в БД GitID;
- вызовет `start.sh` — определит LAN IP и применит его к `.env` и `redirect_uris`;
- предложит настроить git identity (`user.name`/`user.email`) через `install-user.sh`.

После установки откройте:
- `https://<IP>/store/` — GitStore
- `https://<IP>/hub/` — GitProject
- `https://<IP>/gitid/` — GitID

> При первом открытии браузер покажет предупреждение о самоподписанном
> сертификате — нажмите «Дополнительно» → «Перейти на сайт» (в Safari —
> «Посетить этот сайт»).

### 2. Смена IP (если компьютер сменил адрес в сети)
~~~bash
bash ~/gitproject/start.sh
~~~

Скрипт определит новый IP, обновит `.env` GitID/GitStore и `redirect_uris`
клиента `GitStore` в БД GitID, перезапустит `gitid.service` и `gitstore.service`.
Никаких прав root не требует.

### 3. Настройка git identity (опционально)
~~~bash
~/gitproject/bin/install-user.sh
~~~
Задаёт глобальные `user.name`, `user.email` и `credential.helper`.
Установщик предлагает это сделать в конце `install.sh`.

### 4. Клонирование проектов в контейнер
~~~bash
git clone https://gitverse.ru/<owner>/<slug>.git ~/gitproject/projects/<slug>
~/gitproject/bin/lib/project/gitproject-sync.sh fix
~~~

Проект станет доступен в хабе по `https://<IP>/hub/project/<slug>/`,
а его веб-интерфейс (если есть docroot) — по `https://<IP>/hub/app/<slug>/`.

### 5. Обновление хаба
Обновление окружения хаба — только из репозитория `Sokol491` на GitVerse:
~~~bash
~/gitproject/bin/hub/gitproject-update.sh
~~~

### 6. Настройка хостов и токенов (опционально)
`.env` хаба создаётся вручную — установщик его не трогает (там пароль LAN
и токены хостов, у каждого пользователя свои):
~~~bash
cp ~/gitproject/.env.example ~/gitproject/.env
chmod 600 ~/gitproject/.env
# заполните *_HUB_USER / *_HUB_TOKEN / *_PROJECT_USER / *_PROJECT_TOKEN
# и при необходимости NETWORK_PASSWORD для Basic Auth из LAN
~~~

### 7. Credential helper (ручная настройка, если не использовали install-user.sh)
<details>
<summary>Альтернативный способ</summary>

~~~bash
# 1. Права на helper и служебные файлы
chmod 700 bin/lib/git-credential-multi.sh bin/*

# 2. Подключаем credential helper глобально
git config --global credential.helper "$HOME/gitproject/bin/lib/git-credential-multi.sh"

# 3. Идентификация автора коммитов
git config --global user.name "Ваше Имя"
git config --global user.email "ваш_email@example.com"
~~~

</details>

### Диагностика
~~~bash
systemctl --user status gitproject.service gitstore.service gitid.service --no-pager
ss -tlnp | grep -E '8000|8080|8081'
curl -sk https://<IP>/gitid/.well-known/openid-configuration | head -n 5
journalctl --user -u gitproject -n 20 --no-pager
journalctl --user -u gitstore  -n 20 --no-pager
journalctl --user -u gitid     -n 20 --no-pager
~~~

Проверка helper (токен маскируется):
~~~bash
printf 'protocol=https\nhost=gitverse.ru\n\n' \
  | "$HOME/gitproject/bin/lib/git-credential-multi.sh" get \
  | sed -E 's/^(password=).*/\1[скрыто]/'
~~~

## 🧩 Статус интеграций
<details>
<summary>Показать полный список платформ и статусов</summary>

| Платформа | Статус |
|-----------|--------|
| 🇷🇺 GitVerse (gitverse.ru) — платформа от Сбера| ✅ Интегрирована |
| 🇷🇺 GitFlic (gitflic.ru) — платформа от Астра| ✅ Интегрирована |
| 🇷🇺 SourceCraft (sourcecraft.dev) — платформа от Яндекса| ✅ Интегрирована |
| 🇷🇺 Mos.hub (hub.mos.ru) — Московская облачная платформа с ИИ-ассистентом «КоДИТ» и антивирусным сканированием| ✅ Интегрирована |
| 🇷🇺 AltLinux Space (altlinux.space) — платформа от Alt Linux| ✅ Интегрирована |
| 🌐 GitHub (github.com)| ✅ Интегрирована |
| 🌐 GitLab (gitlab.com)| ✅ Интегрирована |
| 🌐 Codeberg (codeberg.org)| ✅ Интегрирована |
| 🌐 Gitea (gitea.com)| ✅ Интегрирована |
| 🌐 Forgejo (Forgejo.org)| ✅ Интегрирована |
| 🌐 GOSH (gosh.sh) — Git Open Source Hodler| ❌ Не планируется |
| 🌐 Bitbucket (bitbucket.org)| ❌ Не планируется |
| 🇷🇺 КОД'ОК (kodok.dev)| ❌ Не планируется |
| 🇷🇺 AppSec.Code (appsec.global/appseccode)| ❌ Не планируется |
| 🇷🇺 Fenix (РТК) — (rtk-market.ru/product/fenix)| ❌ Не планируется |
| 🇷🇺 КОД (Сфера) — (sferaplatform.ru/kod)| ❌ Не планируется |
| 🇷🇺 RedOS (osgit.red-soft.ru)| ❌ Не планируется |
| 🇷🇺 НИЦ СТРАТКОМ (git.rdecs.org) — Научно-исследовательский центр стратегических коммуникаций (НИЦ Стратком) | ❌ Не планируется |
| 🌐 Huggingface (huggingface.co) | ⚠️ В процессе интеграции |
| 🌐 GitCode (gitcode.com)| ❌ Не планируется |

**Обозначения:**
· ✅ - Интегрирован
· ⚠️ - В процессе интеграции
· ❌ - На данный момент интеграция не планируется
· 🇷🇺 - Российский Git-хостинг
· 🌐 - Международный Git-хостинг
</details>

## 🔗 Зеркала проекта
**Основной репозиторий:** 🇷🇺 [GitVerse](https://gitverse.ru/Sokol491/gitproject)

<details>
<summary>Показать все зеркала (список постоянно пополняется)</summary>

- 🇷🇺 [GitFlic](https://gitflic.ru/project/sokol491/gitproject)
- 🇷🇺 [SourceCraft](https://sourcecraft.dev/sokol491/gitproject)
- 🇷🇺 [Mos.hub](https://hub.mos.ru/mrsokol491/gitproject)
- 🇷🇺 [AltLinux Space](https://altlinux.space/mrsokol491/gitproject)
- 🌐 [GitHub](https://github.com/mrsokol491/gitproject)
- 🌐 [GitLab](https://gitlab.com/sokol491/gitproject)
- 🌐 [Codeberg](https://codeberg.org/mrsokol491/gitproject)
- 🌐 [Gitea](https://gitea.com/mrsokol491/gitproject)
- 🌐 [Forgejo](https://v17.next.forgejo.org/sokol491/gitproject)
- 🌐 ⚠️[Huggingface](https://huggingface.co/datasets/Sokol491/gitproject)

</details>

## 🌐 Порты и URL
Снаружи (через nginx, HTTPS с самоподписанным сертификатом):
- `https://<IP>/store/` — GitStore
- `https://<IP>/hub/` — GitProject
- `https://<IP>/gitid/` — GitID
- `https://<IP>/<slug>/` — приложения GitStore
- `https://<IP>/hub/project/<slug>/` — страница управления проектом в хабе
- `https://<IP>/hub/app/<slug>/` — веб-интерфейс проекта GitProject

Внутри (только `127.0.0.1`, наружу не торчат):
- `127.0.0.1:8000` — хаб (`gitproject.service`)
- `127.0.0.1:8080` — GitStore (`gitstore.service`)
- `127.0.0.1:8081` — GitID (`gitid.service`)

## 🛠 Команды управления
Все скрипты в `bin/` требуют права `700`. Токены подставляются из `.env` через credential helper; в выводе команд маскируются (`[скрыто]`).

- `~/gitproject/install.sh` — установка с нуля (PHP, nginx, composer, gitstore, gitid, systemd, HTTPS).
- `~/gitproject/start.sh` — перечитать текущий IP и применить (после смены сети/DHCP).
- `~/gitproject/bin/install-user.sh` — `user.name`, `user.email`, `credential.helper`.
- `~/gitproject/bin/hub/gitproject-update.sh` — обновить хаб из GitVerse.
- `~/gitproject/bin/lib/project/gitproject-sync.sh` — синхронизация проекта.
- `~/gitproject/bin/gitproject-scan.sh` — сканирование хостов и проектов.
- `~/gitproject/bin/setup-systemd.sh` — пересоздать/перезапустить systemd-службы.

## 🔒 Безопасность
- Секреты только в `.env` (600); маскированный просмотр: `sed -E 's/=(.+)$/=[\скрыто]/' ~/gitproject/.env`
- Токены: ограниченные права, срок 1–2 дня, после работ отзываются.
- Защита от PHP2Shell (CVE-2026-109618/9):
  - Обновить PHP до патчной версии (>= 8.1.33, 8.2.25, 8.3.12, 8.4.0+).
  - Настроить `disable_functions` и `open_basedir` в `php.ini`.
- PHP-службы слушают `127.0.0.1` — снаружи только nginx (80/443). Прямой доступ к `:8000`/`:8080`/`:8081` закрыт.
- Роутер: forbidden-список (`.env`, `bin/`, `data/`, `projects/`, `*.md`), защита от path traversal (realpath + проверка префикса docroot).
- GitID хранит только `username`, `nickname` и хэш пароля (argon2id). Персональные данные не собираются.
- Самоподписанный сертификат: браузер покажет предупреждение при первом входе — это нормально для LAN.

## 📝 Логи
- `data/workspace.log`, `data/workspace-error.log` — логи хаба (если включены).
- `journalctl --user -u gitproject` — stdout/stderr PHP-сервера хаба.
- `journalctl --user -u gitstore` — логи GitStore.
- `journalctl --user -u gitid` — логи GitID.
- `data/setup-systemd.log` — вывод последнего запуска «Настроить автозапуск» из UI.
- `data/*.log` — в репозиторий не попадают.

## 📄 Лицензия
Apache License 2.0 — полный текст в [LICENSE](https://github.com/mrsokol491/gitproject/blob/master/LICENSE).
Выбор обусловлен упором на российское ПО: лицензия принята в РФ-практике (Яндекс, Сбер, VK), даёт явную патентную защиту и совместима с GPL.

## 📚 Документация скриптов
`doc/` — инструкция по каждому `bin/*.sh`: все флаги, режимы, коды подтверждения, ограничения и примеры вызова. Оглавление: `doc/README.md`.

Документация по интеграции GitID в свои приложения: `~/gitproject/gitid/doc/README.md` (в репозитории gitid).
