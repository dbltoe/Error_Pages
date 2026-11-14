#!/bin/bash
# Error Pages: the rig cycle. On each F:\zclab site it mounts the plugin,
# installs it, exercises the storefront and the admin pages over HTTP,
# uninstalls, unmounts, and proves the site is back to as-found.
#
#   bash tests/rig_cycle.sh                 all six sites
#   bash tests/rig_cycle.sh zc222           one site
#   bash tests/rig_cycle.sh zc158 zc300     several
#
# Needs the rig running (F:\zclab\bin\start-rig.ps1). It does not reset any
# database and does not restart Apache, so it is safe beside the standing
# mounts on the rig. It is not part of run_all.ps1: that suite needs no rig.
#
# Working files (cookie jar, fetched pages, before-snapshots) go to a temp
# folder, never into the repository. Exit code 1 when any check fails or any
# site is not left as found.

REPO_WIN=$(cd "$(dirname "$0")/.." && cygpath -w "$PWD")
if [ -z "$(ls "$(dirname "$0")"/../zc_plugins/ErrorPages/*/manifest.php 2>/dev/null)" ]; then
    echo "cannot find the plugin from $0"; exit 1
fi
LAB=/f/zclab
WORK=$(mktemp -d "${TMPDIR:-/tmp}/errpg-rig.XXXXXX")
trap 'rm -rf "$WORK"' EXIT
UA="Mozilla/5.0 (Windows NT 10.0; Win64; x64) Chrome/130 Safari/537.36"
MYSQL="${EP_MYSQL:-$HOME/tools/mariadb/bin/mysql.exe}"

declare -A PORTS=([zc158]=8158 [zc200]=8200 [zc210]=8210 [zc222]=8222 [zc230]=8230 [zc300]=8300)
SITES=("$@")
[ ${#SITES[@]} -eq 0 ] && SITES=(zc158 zc200 zc210 zc222 zc230 zc300)

pass=0; fail=0
ok(){ if [ "$2" = "$3" ]; then pass=$((pass+1)); echo "  ok   $1"; else fail=$((fail+1)); echo "  FAIL $1 (got '$2', want '$3')"; fi; }
code(){ curl -s -o "$OUT" -w "%{http_code}" -A "$UA" "$@"; }
ours(){ grep -c 'error-pages-plugin' "$OUT"; }
my(){ "$MYSQL" -h 127.0.0.1 -P 3399 -u root --skip-ssl-verify-server-cert "$SITE" -N -e "$1" 2>/dev/null; }
rig(){ powershell -ExecutionPolicy Bypass -File "F:\\zclab\\bin\\$1" "${@:2}" | tail -1; }

cycle(){
    SITE=$1; PORT=${PORTS[$SITE]}
    S=$LAB/sites/$SITE; B=http://127.0.0.1:$PORT
    JAR=$WORK/jar-$SITE.txt; OUT=$WORK/out-$SITE.html
    pass=0; fail=0

    echo "===== $SITE ($(grep -o "PROJECT_VERSION_M[AI][JN]OR', '[0-9.a-z-]*" "$S/includes/version.php" | tr '\n' ' '))"
    if [ -e "$S/zc_plugins/ErrorPages" ] || [ -e "$S/404.shtml" ]; then
        echo "  SKIPPED: Error Pages is already mounted or built here; this cycle starts from a clean site"
        return 1
    fi
    if [ "$(curl -s -o /dev/null -m 30 -w '%{http_code}' "$B/")" != "200" ]; then
        echo "  SKIPPED: $B/ does not answer 200; is the rig running?"
        return 1
    fi
    git -C "$S" status --porcelain --untracked-files=all > "$WORK/git-before-$SITE.txt"
    ls "$S/logs" > "$WORK/logs-before-$SITE.txt"
    NDDBC=$(md5sum < "$S/nddbc.html")

    # --- mount and install ---------------------------------------------------
    rig link-plugin.ps1 -Path "$REPO_WIN" -Site "$SITE" -Copy
    if [ -z "$(ls "$S"/zc_plugins/ErrorPages/*/manifest.php 2>/dev/null)" ]; then
        echo "  STOPPED: the plugin did not mount from $REPO_WIN; nothing was installed"
        return 1
    fi
    rig install-plugin.ps1 -Key ErrorPages -Site "$SITE"
    ok "plugin_control status" "$(my "SELECT status FROM plugin_control WHERE unique_key='ErrorPages'")" "1"
    ok "config rows" "$(my "SELECT COUNT(*) FROM configuration WHERE configuration_key LIKE 'ERRPG\_%'")" "26"
    ok "admin page row" "$(my "SELECT COUNT(*) FROM admin_pages WHERE page_key='toolsErrorPages'")" "1"

    # --- storefront: the pages are built on the first view --------------------
    ok "home 200" "$(code "$B/")" "200"
    ok "404.shtml ours" "$(grep -c error-pages-plugin "$S/404.shtml" 2>/dev/null)" "1"
    ok "503.shtml ours" "$(grep -c error-pages-plugin "$S/503.shtml" 2>/dev/null)" "1"
    ok "nddbc.html ours" "$(grep -c error-pages-plugin "$S/nddbc.html" 2>/dev/null)" "1"
    ok "nddbc original kept" "$(md5sum < "$S/nddbc.html.errpg-original")" "$NDDBC"
    ok "logo in page" "$(grep -c 'class="ep-logo" href' "$S/404.shtml")" "1"
    grep -o '<a class="ep-logo[^>]*>.\{0,120\}' "$S/404.shtml" | head -1 | sed 's/^/       /'
    M1=$(stat -c %Y "$S/404.shtml"); sleep 2
    ok "known page 200" "$(code "$B/index.php?main_page=contact_us")" "200"
    ok "known page not ours" "$(ours)" "0"
    ok "no rebuild on next view" "$(stat -c %Y "$S/404.shtml")" "$M1"
    ok "unknown main_page 404" "$(code "$B/index.php?main_page=zz_no_such")" "404"
    ok "unknown main_page ours" "$(ours)" "1"
    ok "page_not_found 404" "$(code "$B/index.php?main_page=page_not_found")" "404"
    ok "page_not_found ours" "$(ours)" "1"

    # --- Report This Error: one row, a repeat counted, another host refused ---
    ok "report POST 200" "$(code -X POST --data-urlencode "errpg_url=$B/old-thing.html" --data-urlencode "errpg_ref=https://example.com/a" "$B/index.php?main_page=errpg_report")" "200"
    ok "thanks page" "$(grep -c 'Thank you. We have been told' "$OUT")" "1"
    code -X POST --data-urlencode "errpg_url=$B/old-thing.html" "$B/index.php?main_page=errpg_report" >/dev/null
    code -X POST --data-urlencode "errpg_url=https://evil.example/x" "$B/index.php?main_page=errpg_report" >/dev/null
    ok "report rows" "$(my "SELECT CONCAT(COUNT(*),'/',SUM(reports)) FROM errpg_reports")" "1/2"

    # --- admin, through the rig's auto-login -----------------------------------
    rm -f "$JAR"; curl -s -o /dev/null -c "$JAR" -L -A "$UA" "$B/admin/zclab-login.php?t=$RANDOM"
    ok "admin page 200" "$(code -b "$JAR" "$B/admin/index.php?cmd=error_pages")" "200"
    ok "admin page is ours" "$(grep -c 'Rebuild Pages' "$OUT")" "1"
    ok "admin script values hex-encoded" "$(grep -c 'var marker = "\\u003C' "$OUT")" "1"
    ok "admin script holds no raw marker" "$(grep -c 'var marker = "<' "$OUT")" "0"
    ok "admin lists report" "$(grep -c 'old-thing.html' "$OUT")" "1"
    ok "readme page 200" "$(code -b "$JAR" "$B/admin/index.php?cmd=error_pages_readme")" "200"
    ok "readme renders" "$(grep -c 'What your visitors see' "$OUT")" "1"
    ok "plugin manager 200" "$(code -b "$JAR" "$B/admin/index.php?cmd=plugin_manager")" "200"
    ok "tools menu entry" "$(grep -c 'cmd=error_pages"' "$OUT" | sed 's/^[1-9][0-9]*$/yes/')" "yes"

    # --- uninstall puts everything back ----------------------------------------
    rig install-plugin.ps1 -Key ErrorPages -Site "$SITE" -Uninstall
    ok "uninstall: 404.shtml gone" "$(ls "$S/404.shtml" 2>/dev/null)" ""
    ok "uninstall: 503.shtml gone" "$(ls "$S/503.shtml" 2>/dev/null)" ""
    ok "uninstall: nddbc restored" "$(md5sum < "$S/nddbc.html")" "$NDDBC"
    ok "uninstall: backup gone" "$(ls "$S/nddbc.html.errpg-original" 2>/dev/null)" ""
    ok "uninstall: config rows" "$(my "SELECT COUNT(*) FROM configuration WHERE configuration_key LIKE 'ERRPG\_%'")" "0"
    ok "uninstall: table dropped" "$(my "SHOW TABLES LIKE 'errpg%'")" ""
    ok "uninstall: admin page row" "$(my "SELECT COUNT(*) FROM admin_pages WHERE page_key='toolsErrorPages'")" "0"
    ok "home 200 after uninstall" "$(code "$B/")" "200"
    ok "unknown page back to core" "$(code "$B/index.php?main_page=zz_no_such" | sed 's/^30[12]$/redirect/')" "redirect"

    # --- unmount, and the site is as found --------------------------------------
    rig link-plugin.ps1 -Path "$REPO_WIN" -Site "$SITE" -Remove
    my "DELETE FROM plugin_control WHERE unique_key='ErrorPages'"
    ok "no new files in logs/" "$(ls "$S/logs" | diff - "$WORK/logs-before-$SITE.txt" | grep -c '^<')" "0"
    ok "worktree back to as-found" "$(git -C "$S" status --porcelain --untracked-files=all | diff - "$WORK/git-before-$SITE.txt" | grep -c '^[<>]')" "0"
    echo "  RESULT $SITE: $pass passed, $fail failed"
    [ $fail -eq 0 ]
}

bad=()
for site in "${SITES[@]}"; do
    if [ -z "${PORTS[$site]}" ]; then echo "unknown site: $site"; bad+=("$site"); continue; fi
    cycle "$site" || bad+=("$site")
done

echo
if [ ${#bad[@]} -eq 0 ]; then
    echo "ALL GREEN: ${SITES[*]}"
else
    echo "FAILED: ${bad[*]}"
    exit 1
fi
