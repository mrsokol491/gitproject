#!/usr/bin/env bash
_detect_hub_root() {
  local d
  d="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)" || return 1
  while [ "$d" != "/" ]; do
    if [ -d "$d/bin/hub" ] && [ -f "$d/router.php" ]; then
      echo "$d"; return 0
    fi
    d="$(dirname "$d")"
  done
  return 1
}
HUB_ROOT="${HUB_ROOT:-$(_detect_hub_root || echo "$HOME/gitproject")}"
# gitproject-scan.sh — параллельное сканирование хостов на наличие репозиториев.
# Результаты: data/temp/scan_<host>.json и сводка data/temp/scan_status.json.

set -uo pipefail

source "$HUB_ROOT/bin/lib/common.sh"

HUB="$HUB_ROOT"
ENV_FILE="$HUB/.env"
HOSTS_JSON="$HUB/config/hosts.json"
PROJECTS_DIR="$HUB/projects"
TEMP_DIR="$HUB/data/temp"

# Параллелизм: хосты волнами × проекты волнами = максимум HOST_PARALLEL*PROJECT_PARALLEL
HOST_PARALLEL=4
PROJECT_PARALLEL=4
REMOTE_TIMEOUT=8

mkdir -p "$TEMP_DIR"

SINGLE_PROJECT=""

# Жёстко отключаем интерактив: git не должен спрашивать пароль в терминале
export GIT_TERMINAL_PROMPT=0
export GIT_ASKPASS=/bin/true

# ============================================================================
# Хосты с настроенными токенами (не placeholder)
# ============================================================================
configured_hosts() {
    local env_content
    env_content="$(cat "$ENV_FILE")"
    local -a result=()
    while IFS= read -r line; do
        [[ "$line" =~ ^([A-Z_]+)_HUB_TOKEN=(.+)$ ]] || continue
        local prefix="${BASH_REMATCH[1]}" token="${BASH_REMATCH[2]}"
        [[ "$token" == "placeholder" || -z "$token" ]] && continue
        local host_id
        host_id="$(echo "$prefix" | tr '[:upper:]' '[:lower:]' | sed 's/_$//')"
        result+=("$host_id")
    done <<< "$env_content"
    printf '%s\n' "${result[@]}" | sort -u
}

# ============================================================================
# URL репозитория для хоста и slug
# ============================================================================
repo_url_for() {
    local host_id="$1" slug="$2"
    local url_template owner_var owner
    url_template="$(jq -r --arg id "$host_id" '.[$id].url_template // empty' "$HOSTS_JSON" 2>/dev/null)"
    [ -z "$url_template" ] && return 1
    owner_var="$(echo "$host_id" | tr '[:lower:]' '[:upper:]')_HUB_USER"
    owner="$(sed -n "s/^${owner_var}=//p" "$ENV_FILE" 2>/dev/null | tail -n 1 | tr -d '\r')"
    [ -z "$owner" ] && owner="sokol491"
    local url="${url_template//\{owner\}/$owner}"
    url="${url//\{slug\}/$slug}"
    echo "$url"
}

# ============================================================================
# Проверка одного проекта (вызывается в фоне, пишет один JSON-объект)
# ============================================================================
probe_one() {
    local host_id="$1" slug="$2" out="$3"
    local url
    if ! url="$(repo_url_for "$host_id" "$slug")"; then
        jq -n --arg s "$slug" '{slug:$s,status:"error",local_sha:null,remote_sha:null}' > "$out"
        return
    fi

    local repo_path="$PROJECTS_DIR/$slug"
    [ "$slug" = "gitproject" ] && repo_path="$HUB"

    local local_sha="null"
    if [ -d "$repo_path/.git" ]; then
        local_sha="$(git -C "$repo_path" rev-parse master 2>/dev/null || echo '')"
    fi
    [ -z "$local_sha" ] && local_sha="null"

    # Сетевой запрос с таймаутом и без интерактива
    local remote_sha
    remote_sha="$(timeout "$REMOTE_TIMEOUT" git ls-remote --heads "$url" master 2>/dev/null \
        | awk '{print $1}' | head -n1)"

    local status
    if [ -z "$remote_sha" ]; then
        status="missing"; remote_sha="null"
    elif [ "$local_sha" = "$remote_sha" ]; then
        status="synced"
    elif [ "$local_sha" = "null" ]; then
        status="remote_only"
    else
        local mb
        mb="$(git -C "$repo_path" merge-base "$local_sha" "$remote_sha" 2>/dev/null || echo '')"
        if   [ "$mb" = "$remote_sha" ]; then status="ahead"
        elif [ "$mb" = "$local_sha" ];  then status="behind"
        else status="diverged"; fi
    fi

    jq -n --arg slug "$slug" --arg url "$url" --arg status "$status" \
       --arg l "$local_sha" --arg r "$remote_sha" \
       '{slug:$slug, url:$url, status:$status,
         local_sha:($l|if .=="null" then null else . end),
         remote_sha:($r|if .=="null" then null else . end)}' > "$out"
}

# ============================================================================
# Сканирование одного хоста (проекты параллельно волнами)
# ============================================================================
scan_host() {
    local host_id="$1"
    local out_file="$TEMP_DIR/scan_${host_id}.json"
    local ts; ts="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    local tmpdir; tmpdir="$(mktemp -d "$TEMP_DIR/.scan_${host_id}_XXXXXX")"

    local -a slugs=()
    if [ -d "$PROJECTS_DIR" ]; then
        while IFS= read -r d; do
            [ -d "$d/.git" ] && slugs+=("$(basename "$d")")
        done < <(find "$PROJECTS_DIR" -maxdepth 1 -mindepth 1 -type d 2>/dev/null | sort)
    fi
    slugs+=("gitproject")

    local i=0
    for slug in "${slugs[@]}"; do
        probe_one "$host_id" "$slug" "$tmpdir/${host_id}.json" &
        i=$((i+1))
        if (( i % PROJECT_PARALLEL == 0 )); then wait; fi
    done
    wait

    local projects_json
    projects_json="$(jq -s 'sort_by(.slug)' "$tmpdir"/*.json 2>/dev/null)"
    [ -z "$projects_json" ] && projects_json="[]"
    rm -rf "$tmpdir"

    local summary
    summary="$(jq '{
        total: length,
        synced:   (map(select(.status=="synced"))|length),
        behind:   (map(select(.status=="behind" or .status=="remote_only"))|length),
        ahead:    (map(select(.status=="ahead"))|length),
        diverged: (map(select(.status=="diverged"))|length),
        missing:  (map(select(.status=="missing"))|length)
    }' <<< "$projects_json")"

    jq -n --arg host "$host_id" --arg ts "$ts" \
       --argjson projects "$projects_json" --argjson summary "$summary" \
       '{host:$host, scanned_at:$ts, configured:true, projects:$projects, summary:$summary}' \
       > "$out_file"

    echo "  ✓ $host_id: $(jq -r '.summary|
        "synced=\(.synced) behind=\(.behind) ahead=\(.ahead) diverged=\(.diverged) missing=\(.missing)"' "$out_file")"
}

# ============================================================================
# Главная: хосты параллельно волнами
# ============================================================================
# ============================================================================
# Сканирование одного проекта по всем configured-хостам (параллельно)
# ============================================================================
scan_single_project() {
    local slug="$1"
    local out_file="$TEMP_DIR/scan_project_${slug}.json"
    local ts; ts="$(date -u +%Y-%m-%dT%H:%M:%SZ)"
    local tmpdir; tmpdir="$(mktemp -d "$TEMP_DIR/.scanproj_${slug}_XXXXXX")"

    local -a hosts=()
    while IFS= read -r h; do [ -n "$h" ] && hosts+=("$h"); done < <(configured_hosts)

    if [ ${#hosts[@]} -eq 0 ]; then
        print_warn "    Нет хостов с настроенными токенами"
        rm -rf "$tmpdir"
        jq -n --arg s "$slug" --arg ts "$ts" \
           '{slug:$s, scanned_at:$ts, hosts:[], summary:{}}' > "$out_file"
        return 0
    fi

    print_info "    Хосты: ${hosts[*]}"
    echo ""

    local i=0
    for host_id in "${hosts[@]}"; do
        probe_one "$host_id" "$slug" "$tmpdir/${host_id}.json" &
        i=$((i+1))
        if (( i % PROJECT_PARALLEL == 0 )); then wait; fi
    done
    wait

    # probe_one пишет {slug,url,status,local_sha,remote_sha} — добавляем host
    local hosts_json
    hosts_json="$(for f in "$tmpdir"/*.json; do
        local hid
        hid="$(basename "$f" .json)"
        jq --arg h "$hid" '. + {host:$h}' "$f"
    done | jq -s 'sort_by(.host)')"
    [ -z "$hosts_json" ] && hosts_json="[]"

    # summary: сколько хостов в каком статусе
    local summary
    summary="$(jq '{
        total: length,
        synced:   (map(select(.status=="synced"))|length),
        behind:   (map(select(.status=="behind" or .status=="remote_only"))|length),
        ahead:    (map(select(.status=="ahead"))|length),
        diverged: (map(select(.status=="diverged"))|length),
        missing:  (map(select(.status=="missing"))|length)
    }' <<< "$hosts_json")"

    jq -n --arg slug "$slug" --arg ts "$ts" \
       --argjson hosts "$hosts_json" --argjson summary "$summary" \
       '{slug:$slug, scanned_at:$ts, hosts:$hosts, summary:$summary}' \
       > "$out_file"

    rm -rf "$tmpdir"

    print_success "    ✓ Готово: $out_file"
    echo ""
    echo "    Сводка:"
    jq -r '.hosts[] | "      \(.host): \(.status)"' "$out_file"
}


main() {
    load_env

    # Разбор аргументов: --project <slug>
    while [ $# -gt 0 ]; do
        case "$1" in
            --project)
                SINGLE_PROJECT="${2:-}"
                [ -n "$SINGLE_PROJECT" ] || { print_error "--project требует slug"; exit 2; }
                shift 2 ;;
            *) print_error "Неизвестный аргумент: $1"; exit 2 ;;
        esac
    done

    if [ -n "$SINGLE_PROJECT" ]; then
        print_header "==> Сканирование одного проекта: $SINGLE_PROJECT"
        scan_single_project "$SINGLE_PROJECT"
        exit 0
    fi

    print_header "==> Сканирование хостов (параллельно)"
    print_info "    Каталог: $TEMP_DIR"

    local -a hosts=()
    while IFS= read -r h; do [ -n "$h" ] && hosts+=("$h"); done < <(configured_hosts)

    if [ ${#hosts[@]} -eq 0 ]; then
        print_warn "    Нет хостов с настроенными токенами"; exit 0
    fi
    print_info "    Хосты: ${hosts[*]}"
    echo ""

    local i=0
    for host_id in "${hosts[@]}"; do
        scan_host "$host_id" &
        i=$((i+1))
        if (( i % HOST_PARALLEL == 0 )); then wait; fi
    done
    wait

    # Сводка scan_status.json
    local hosts_array
    hosts_array="$(printf '%s\n' "${hosts[@]}" | jq -R -s 'split("\n")|map(select(length>0))')"
    local -a files=()
    for h in "${hosts[@]}"; do files+=("$TEMP_DIR/scan_${h}.json"); done

    jq -n --arg ts "$(date -u +%Y-%m-%dT%H:%M:%SZ)" --argjson ids "$hosts_array" \
       '{scanned_at:$ts, hosts:($ids|map(. as $id|{($id): input})|add)}' \
       $(printf '%s ' "${files[@]}") > "$TEMP_DIR/scan_status.json"

    if [ ! -s "$TEMP_DIR/scan_status.json" ]; then
        jq -n --arg ts "$(date -u +%Y-%m-%dT%H:%M:%SZ)" \
           '{scanned_at:$ts, hosts:{}, error:"Не удалось собрать сводку"}' \
           > "$TEMP_DIR/scan_status.json"
    fi

    print_success "    ✓ Готово. Результат: $TEMP_DIR/scan_status.json"
}

main "$@"
