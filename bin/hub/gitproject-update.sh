#!/usr/bin/env bash
# gitproject-update.sh — обновление хаба из GitVerse: stable (релиз-тег) или edge (master).
# Обновление: merge -X theirs. Даунгрейд: общие файлы к цели, локальные новые сохраняются.
# Даунгрейд НЕ блокируется: кнопка «Стабильная» всегда возвращает файлы к релизу.
# Идемпотентность: общие файлы совпадают → только метка версии. Backup + stash. Без force-push.
# Портативно: remote gitverse создаётся сам; origin на GitVerse используется как есть.
# Identity-guard: repo-local user.name/email, если глобальный не настроен (новые устройства).
set -euo pipefail
HUB="$(cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.." && pwd)"
# Источник обновлений: HUB_UPDATE_HOST/OWNER/SLUG из .env с fallback на дефолт
_HUB_ENV_FILE="${HUB_ROOT:-$HUB}/.env"
_read_hub_env() {
  local key="$1" val
  [ -f "$_HUB_ENV_FILE" ] || return 0
  val="$(sed -n "s/^${key}=//p" "$_HUB_ENV_FILE" 2>/dev/null | tail -n 1 | tr -d '\r')"
  printf '%s' "$val"
}
UPDATE_HOST="$(_read_hub_env HUB_UPDATE_HOST)"; UPDATE_HOST="${UPDATE_HOST:-gitverse.ru}"
UPDATE_OWNER="$(_read_hub_env HUB_UPDATE_OWNER)"; UPDATE_OWNER="${UPDATE_OWNER:-Sokol491}"
UPDATE_SLUG="$(_read_hub_env HUB_UPDATE_SLUG)"; UPDATE_SLUG="${UPDATE_SLUG:-gitproject}"
REMOTE="gitverse"; REMOTE_URL="https://${UPDATE_HOST}/${UPDATE_OWNER}/${UPDATE_SLUG}.git"; BRANCH="master"
CHANNEL="${1:-stable}"; ASSUME_YES=0
[ "${2:-}" = "--yes" ] && ASSUME_YES=1
log(){ printf '%s\n' "$*" >&2; }
die(){ log "✗ ОШИБКА: $*"; exit 1; }
case "$CHANNEL" in stable|edge) ;; *) die "канал: stable|edge" ;; esac
cd -- "$HUB"
git rev-parse --is-inside-work-tree >/dev/null 2>&1 || die "не git-репозиторий"
if ! git config user.email >/dev/null 2>&1 || ! git config user.name >/dev/null 2>&1; then
  git config user.name "GitProject Hub"
  git config user.email "hub@localhost"
  log "ℹ repo-local git identity задан (глобальный не настроен)"
fi
if git remote get-url "$REMOTE" >/dev/null 2>&1; then
  CUR="$(git remote get-url "$REMOTE")"
  if [ "$CUR" != "$REMOTE_URL" ]; then
    log "ℹ remote $REMOTE: выравниваю URL на $REMOTE_URL"
    git remote set-url "$REMOTE" "$REMOTE_URL"
  fi
elif [ "$(git remote get-url origin 2>/dev/null || true)" = "$REMOTE_URL" ]; then
  REMOTE="origin"
  log "ℹ Использую remote origin (клон с GitVerse)"
else
  log "ℹ Добавляю remote $REMOTE → $REMOTE_URL"
  git remote add "$REMOTE" "$REMOTE_URL"
fi
GD="$(git rev-parse --absolute-git-dir)"
if [ -e "$GD/MERGE_HEAD" ] || [ -d "$GD/rebase-merge" ] || [ -d "$GD/rebase-apply" ]; then
  die "незавершённый merge/rebase: сначала --abort"
fi
git fetch "$REMOTE" "$BRANCH" --tags --force >&2 || die "fetch не удался"
LOCAL_SHA="$(git rev-parse HEAD)"
EDGE_SHA="$(git rev-parse "refs/remotes/$REMOTE/$BRANCH")"
STABLE_TAG="$(git tag --list --sort=-v:refname | while IFS= read -r t; do
  case "$t" in *-*) continue ;; esac
  ts="$(git rev-list -n1 "$t" 2>/dev/null || true)"
  [ -n "$ts" ] || continue
  if git merge-base --is-ancestor "$ts" "$EDGE_SHA" 2>/dev/null; then printf '%s' "$t"; break; fi
done)"
[ -n "$STABLE_TAG" ] || die "стабильных тегов нет"
STABLE_SHA="$(git rev-list -n1 "$STABLE_TAG")"
if [ "$CHANNEL" = stable ]; then
  TARGET_SHA="$STABLE_SHA"; TARGET_LABEL="$STABLE_TAG"
else
  TARGET_SHA="$EDGE_SHA"; TARGET_LABEL="$STABLE_TAG-r$(git rev-parse --short=6 "$EDGE_SHA")"
fi
BEHIND="$(git rev-list --count "$LOCAL_SHA..$TARGET_SHA" 2>/dev/null || echo '?')"
AHEAD="$(git rev-list --count "$TARGET_SHA..$LOCAL_SHA" 2>/dev/null || echo '?')"
DIRTY="$(git status --porcelain --untracked-files=no)"
IS_ANCESTOR=0
git merge-base --is-ancestor "$TARGET_SHA" "$LOCAL_SHA" 2>/dev/null && IS_ANCESTOR=1
COMMON_DIFF="$(git diff --name-only --diff-filter=d "$TARGET_SHA" "$LOCAL_SHA" -- $(git ls-tree -r --name-only "$TARGET_SHA") 2>/dev/null || true)"
log "Канал: $CHANNEL | цель: $TARGET_LABEL (${TARGET_SHA:0:7}) | remote: $REMOTE"
log "Локально: ${LOCAL_SHA:0:7} | позади: $BEHIND, впереди: $AHEAD"
if [ -z "$COMMON_DIFF" ] && [ -z "$DIRTY" ]; then
  mkdir -p "$HUB/data"
  printf '%s\n' "$TARGET_LABEL" > "$HUB/data/version.txt"
  log "✓ Уже на $TARGET_LABEL (общие файлы совпадают), метка записана"

# --- Миграция credential.helper после реструктуризации bin/ ---
migrate_credential_helper() {
    local old_path="bin/git-credential-multi.sh"
    local new_path="bin/lib/git-credential-multi.sh"
    local migrated=0

    # Если старый путь ещё существует — миграция не нужна
    if [ -f "$HUB/$old_path" ]; then
        return 0
    fi

    # Если новый путь не существует — нечего мигрировать
    if [ ! -f "$HUB/$new_path" ]; then
        return 0
    fi

    # Мигрируем global config
    local global_helper
    global_helper="$(git config --global credential.helper 2>/dev/null || true)"
    if [[ "$global_helper" == *"$old_path"* ]]; then
        local new_global="${global_helper//$old_path/$new_path}"
        git config --global credential.helper "$new_global"
        log "✓ Мигрирован global credential.helper"
        migrated=$((migrated + 1))
    fi

    # Мигрируем hub repo config
    local hub_helper
    hub_helper="$(git -C "$HUB" config credential.helper 2>/dev/null || true)"
    if [[ "$hub_helper" == *"$old_path"* ]]; then
        local new_hub="${hub_helper//$old_path/$new_path}"
        git -C "$HUB" config credential.helper "$new_hub"
        log "✓ Мигрирован hub credential.helper"
        migrated=$((migrated + 1))
    fi

    # Мигрируем per-project configs
    if [ -d "$HUB/projects" ]; then
        for proj_dir in "$HUB/projects"/*/; do
            [ -d "$proj_dir/.git" ] || continue
            local proj_helper
            proj_helper="$(git -C "$proj_dir" config credential.helper 2>/dev/null || true)"
            if [[ "$proj_helper" == *"$old_path"* ]]; then
                local new_proj="${proj_helper//$old_path/$new_path}"
                git -C "$proj_dir" config credential.helper "$new_proj"
                local proj_name
                proj_name="$(basename "$proj_dir")"
                log "✓ Мигрирован $proj_name credential.helper"
                migrated=$((migrated + 1))
            fi
        done
    fi

    if [ "$migrated" -gt 0 ]; then
        log "✓ Миграция credential.helper завершена: $migrated конфигов"
    fi
}
  refresh_marketplace_hub
  exit 0
fi
DOWNGRADE=0
if [ "$IS_ANCESTOR" -eq 1 ] && [ "$TARGET_SHA" != "$LOCAL_SHA" ]; then
  DOWNGRADE=1
  log "⚠ Даунгрейд: HEAD впереди цели на $AHEAD коммит(ов) — файлы вернутся к $TARGET_LABEL"
  log "  История сохранится в backup, локальные новые файлы останутся, правки уйдут в stash."
fi
if [ "$ASSUME_YES" -ne 1 ]; then
  [ -t 0 ] || die "нужен --yes без tty"
  if [ "$DOWNGRADE" -eq 1 ]; then
    printf 'Откатить файлы к %s? Локальные коммиты (впереди: %s) не удаляются, но файлы вернутся к релизу. (Д/Н): ' "$TARGET_LABEL" "$AHEAD" >&2
  else
    printf 'Обновить до %s? (Д/Н): ' "$TARGET_LABEL" >&2
  fi
  IFS= read -r a || true
  case "$a" in Д|д|Y|y) ;; *) die "отменено" ;; esac
fi
STAMP="$(date +%Y%m%d-%H%M%S)"
BACKUP="backup/pre-update-$STAMP"
git show-ref --verify --quiet "refs/heads/$BACKUP" && BACKUP="$BACKUP-$$"
git branch -- "$BACKUP" "$LOCAL_SHA"
log "Backup: $BACKUP"
if [ -n "$DIRTY" ]; then
  git stash push -m "pre-update-$STAMP" >&2 || die "stash не удался"
  log "Правки в stash (вернуть: git stash pop)"
fi
if [ "$DOWNGRADE" -eq 1 ]; then
  git read-tree -u --reset "$TARGET_SHA" >&2
  while IFS= read -r f; do
    [ -n "$f" ] || continue
    git cat-file -e "$TARGET_SHA:$f" 2>/dev/null && continue
    blob="$(git rev-parse "$LOCAL_SHA:$f")"
    mode="$(git ls-tree "$LOCAL_SHA" -- "$f" | awk '{print $1}')"
    git update-index --add --cacheinfo "$mode,$blob,$f"
    git checkout-index -f -- "$f"
  done < <(git diff --name-only --diff-filter=A "$TARGET_SHA" "$LOCAL_SHA")
  if [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    git commit -qm "update: downgrade $CHANNEL -> $TARGET_LABEL (локальные файлы сохранены)" >&2
  else
    git commit -q --allow-empty -m "update: downgrade $CHANNEL -> $TARGET_LABEL" >&2
  fi
else
  if ! git merge --no-edit -X theirs "$TARGET_SHA" -m "update: $CHANNEL -> $TARGET_LABEL" >&2; then
    git merge --abort 2>/dev/null || true
    die "конфликт: откат, backup $BACKUP"
  fi
fi
mkdir -p "$HUB/data"
printf '%s\n' "$TARGET_LABEL" > "$HUB/data/version.txt"
log "✓ Обновлено до $TARGET_LABEL ($(git rev-parse --short=7 HEAD)), backup: $BACKUP"
refresh_marketplace_hub