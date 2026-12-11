# GitProject Workspace Hub
> Централизованный хаб для управления, проксирования и изоляции проектов Git.

![PHP](https://badge.containerapps.ru/PHP-8.3-blue-php)
![Git](https://badge.containerapps.ru/Git-2.30%2B-orange)
![License](https://badge.containerapps.ru/License-Apache%202.0-green)

![GitProject](https://badge.containerapps.ru/GitProject-v0.1.18-green?style=plastic)

**Владелец:** ![channel](https://badge.containerapps.ru/channel-sokol491-blue-vk?style=plastic&labelColor=black)

## 📌 О проекте
Универсальная оболочка-хаб для работы с репозиториями на нескольких Git-хостах. Поддерживает российские и международные платформы, включая GitVerse, GitFlic, SourceCraft, Mos.hub, GitHub, GitLab и другие.

## 🚀 Быстрый старт
**Требования:** PHP 8.3+, git 2.30+, curl, systemd (опционально).

**Локальный путь:** `~/gitproject`

**Основной репозиторий:** 🇷🇺 [GitVerse](https://gitverse.ru/Sokol491/gitproject)

### 1. Клонирование хаба (из GitVerse)
```bash
git clone https://gitverse.ru/Sokol491/gitproject.git ~/gitproject
cd ~/gitproject
```

### 2. Создать `.env` из шаблона и вписать свои значения
```bash
cp .env.example .env 2>/dev/null || true
chmod 600 .env
```

### 3. Настройка окружения для нового пользователя

После клонирования репозитория и создания `.env` (см. `.env.example`) выполните один раз:

```bash
./bin/install-user.sh
```

### 3. Права на скрипты и подключение credential helper
<details>
<summary>Альтернативный способ - ручная настройка</summary>

```bash
# 1. Права на helper и служебные файлы
chmod 700 bin/lib/git-credential-multi.sh bin/*

# 2. Подключаем credential helper глобально
git config --global credential.helper "$HOME/gitproject/bin/lib/git-credential-multi.sh"

# 3. Идентификация автора коммитов (нужна для merge-коммитов)
git config --global user.name "Ваше Имя"
git config --global user.email "ваш_email@example.com"
```
</details>

### 4. Проверка helper (токен маскируется)
```bash
# helper должен вернуть токен из .env (пароль маскируем)
printf 'protocol=https\nhost=gitverse.ru\n\n' \
  | "$HOME/gitproject/bin/lib/git-credential-multi.sh" get \
  | sed -E 's/^(password=).*/\1[скрыто]/'

# глобальные настройки применились
git config --global --get credential.helper
git config --global --get user.name
git config --global --get user.email
```

### 5. Запуск хаба
```bash
php -S 0.0.0.0:8000 -t ~/gitproject ~/gitproject/router.php
```
Или через systemd:
```bash
systemctl --user enable --now gitproject-workspace.service
sudo loginctl enable-linger $USER
```

### 6. Клонирование проектов в контейнер
```bash
git clone https://gitverse.ru/<owner>/<slug>.git ~/gitproject/projects/<slug>
~/gitproject/bin/lib/project/gitproject-sync.sh fix
```

**Обновление окружения хаба** — только из репозитория Sokol491 на GitVerse:
```bash
~/gitproject/bin/hub/gitproject-update.sh
```

<details>
<summary>Сервис хаба (systemd)</summary>

```bash
systemctl --user status gitproject-workspace.service --no-pager
systemctl --user restart gitproject-workspace.service
systemctl --user enable gitproject-workspace.service
sudo loginctl enable-linger $USER
```

</details>

<details>
<summary>Диагностика</summary>

```bash
ss -tlnp | grep :8000
curl -sI http://127.0.0.1:8000/ | head -n 1
tail -n 20 ~/gitproject/data/workspace.log
tail -n 20 ~/gitproject/data/workspace-error.log
```

</details>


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
- `8000` — хаб (systemd: `gitproject-workspace.service`)
- [http://127.0.0.1:8000/](http://127.0.0.1:8000/) — хаб
- [http://127.0.0.1:8000/](http://127.0.0.1:8000/)< slug >/ — проект

## 🛠 Команды управления
Все скрипты в `bin/` требуют права `700`. Токены подставляются из `.env` через credential helper; в выводе команд маскируются (`[скрыто]`).

## 🔒 Безопасность
- Секреты только в `.env` (600); маскированный просмотр: `sed -E 's/=(.+)$/=[скрыто]/' ~/gitproject/.env`
- Токены: ограниченные права, срок 1–2 дня, после работ отзываются.
- Защита от PHP2Shell (CVE-2026-109618/9):
  - Обновить PHP до патчной версии (>= 8.1.33, 8.2.25, 8.3.12, 8.4.0+).
  - Настроить `disable_functions` и `open_basedir` в `php.ini`.
- Из LAN хаб закрыт HTTP Basic Auth; с `127.0.0.1` — без пароля.
- Роутер: forbidden-список (`.env`, `bin/`, `data/`, `projects/`, `*.md`), защита path traversal (realpath + проверка префикса docroot).

## 📝 Логи
`data/workspace.log`, `data/workspace-error.log`, `data/*.log` — в репозиторий не попадают.

## 📄 Лицензия
Apache License 2.0 — полный текст в [LICENSE](https://github.com/mrsokol491/gitproject/blob/master/LICENSE).
Выбор обусловлен упором на российское ПО: лицензия принята в РФ-практике (Яндекс, Сбер, VK), даёт явную патентную защиту и совместима с GPL.

## 📚 Документация скриптов
`doc/` — инструкция по каждому `bin/*.sh`: все флаги, режимы, коды подтверждения, ограничения и примеры вызова. Оглавление: `doc/README.md`.