#!/usr/bin/env bash
# Install or update only this plugin on EXJE. Pass a known commit to roll back code.
set -Eeuo pipefail
umask 077
die() { printf '%s\n' "$*" >&2; exit 1; }
[[ $EUID == 0 ]] || die 'Запустите от root на exje.'
[[ $# -le 1 ]] || die 'Использование: bash deploy/exje.sh [коммит]'
cd -- "$(dirname -- "${BASH_SOURCE[0]}")/.."
commit=$(git rev-parse --verify "${1:-HEAD}^{commit}")
site=/var/www/ej
plugins="$site/wp-content/plugins"
slug=exje-order-templates
live="$plugins/$slug"
backup_root=/var/backups
command -v php >/dev/null || die 'PHP CLI не найден.'
if [[ -n ${WP_CLI_PHAR:-} ]]; then
    [[ -f $WP_CLI_PHAR && $WP_CLI_PHAR == /* ]] || die 'Укажите абсолютный путь к проверенному WP-CLI PHAR.'
    cli=(php "$WP_CLI_PHAR")
elif command -v wp >/dev/null; then
    cli=(wp)
else
    die 'WP-CLI не найден. Укажите WP_CLI_PHAR с путём к проверенному PHAR.'
fi
wp=("${cli[@]}" --allow-root --path="$site" --skip-themes)
quiet_wp=("${wp[@]}" --skip-plugins)
[[ -f $site/wp-load.php && -d $plugins ]] || die 'Не найден WordPress EXJE.'
exec 9>/run/lock/exje-order-templates-deploy.lock
flock -n 9 || die 'Деплой плагина уже выполняется.'
home=$("${quiet_wp[@]}" option get home)
[[ ${home%/} == https://www.exje.ru ]] || die "Неожиданный адрес WordPress: $home"
[[ $("${quiet_wp[@]}" eval 'echo WP_PLUGIN_DIR;') == "$plugins" ]] ||
    die 'Путь к плагинам отличается от ожидаемого.'
"${quiet_wp[@]}" plugin is-active woocommerce || die 'WooCommerce не активен.'
if [[ -e $live || -L $live ]]; then
    [[ -d $live && ! -L $live && -f $live/$slug.php && ! -L $live/$slug.php ]] ||
        die "Неожиданное содержимое $live. Ничего не изменено."
fi
was_active=0
if "${quiet_wp[@]}" plugin is-active "$slug"; then was_active=1; fi

stage=$(mktemp -d "$plugins/.exje-order-templates-deploy.XXXXXX")
state=none
cleanup() {
    local rc=$?
    if (( rc != 0 )) && [[ $state != none ]]; then
        if (( ! was_active )); then
            if "${quiet_wp[@]}" plugin is-active "$slug"; then
                "${quiet_wp[@]}" plugin deactivate "$slug" || true
            fi
        fi
        if [[ $state == update ]]; then
            mv --exchange --no-copy -T -- "$stage/new" "$live" ||
                { printf 'Не удалось вернуть код. Предыдущая копия: %s\n' "$backup" >&2; return "$rc"; }
        elif ! mv --no-copy -T -- "$live" "$stage/new"; then
            printf 'Не удалось убрать новую папку: %s\n' "$live" >&2
            return "$rc"
        fi
        printf 'Код плагина возвращён в исходное состояние.\n' >&2
    fi
    rm -rf -- "$stage"
    return "$rc"
}
trap cleanup EXIT
trap 'exit 130' INT
trap 'exit 143' TERM
mkdir "$stage/new"
git archive "$commit" -- "$slug.php" includes assets | tar -xf - -C "$stage/new"
[[ -f $stage/new/$slug.php ]] || die 'Главный PHP-файл отсутствует.'
[[ -z $(find "$stage/new" ! -type f ! -type d -print) ]] || die 'В пакете найден объект необычного типа.'
find "$stage/new" -type f -name '*.php' -print0 | xargs -0r -n1 php -l
find "$stage/new" -type d -exec chmod 0755 {} +
find "$stage/new" -type f -exec chmod 0644 {} +
if [[ -d $live ]]; then
    backup=$(mktemp -d "$backup_root/exje-order-templates.XXXXXX")
    cp -a -- "$live" "$backup/$slug"
    printf 'Предыдущая копия: %s\n' "$backup/$slug"
    mv --exchange --no-copy -T -- "$stage/new" "$live"
    state=update
else
    mv --no-copy -T -- "$stage/new" "$live"
    state=install
fi

if (( ! was_active )); then "${wp[@]}" plugin activate "$slug"; fi
"${wp[@]}" plugin is-active "$slug"
"${wp[@]}" eval 'if (!function_exists("\\EXJE\\OrderMail\\ajax_preview")) { WP_CLI::error("EXJE Order Templates did not load."); }'
state=none
printf 'Плагин активен. Коммит: %s\n' "$commit"
