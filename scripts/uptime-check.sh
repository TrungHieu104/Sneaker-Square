#!/usr/bin/env bash
#
# Requests the storefront's key pages and keeps one GitHub issue in step with
# the result: opened when a page stops answering 200, closed once every page
# answers again. The scheduled Uptime workflow runs it; it exits non-zero while
# the site is down, so the failed run is an alert of its own.
#
#   GH_TOKEN=... GH_REPO=owner/repo scripts/uptime-check.sh
#
# curl identifies itself as curl, which the visitor log treats as automated, so
# these requests never reach the shop's analytics.

set -uo pipefail

SITE="${SITE:-https://shop.fulltechapp.com}"
# /goi-y-tim-kiem with no keyword reads the trending searches: a database
# round trip that writes nothing.
PAGES=(/ /san-pham /bai-viet /dang-nhap /goi-y-tim-kiem)
LABEL="mức độ: Critical"
export TITLE="Giám sát: ${SITE#https://} không phản hồi"

table=$'| Trang | Mã HTTP | Thời gian |\n|---|---|---|\n'
down=0

for page in "${PAGES[@]}"; do
  # On a refused or timed-out connection curl still prints 000 for the code.
  read -r code seconds < <(curl -s -o /dev/null -w '%{http_code} %{time_total}\n' \
    --max-time 20 --retry 2 --retry-delay 10 "$SITE$page" || true)
  table+="| \`$page\` | $code | ${seconds}s |"$'\n'
  [ "$code" = 200 ] || down=1
done

printf '%s' "$table"
if [ -n "${GITHUB_STEP_SUMMARY:-}" ]; then
  printf '%s' "$table" >> "$GITHUB_STEP_SUMMARY"
fi

open=$(gh issue list --state open --label "$LABEL" --json number,title \
  --jq '.[] | select(.title == env.TITLE) | .number' | head -n 1)
run="${GITHUB_SERVER_URL:-https://github.com}/${GH_REPO}/actions/runs/${GITHUB_RUN_ID:-}"
now=$(TZ=Asia/Ho_Chi_Minh date '+%H:%M %d/%m/%Y')

if [ "$down" = 1 ]; then
  # One issue per outage: while it is open, the red runs are the record.
  if [ -z "$open" ]; then
    gh issue create --title "$TITLE" --label "$LABEL" --label "trạng thái: mới" \
      --body "Lần kiểm tra lúc $now (giờ Việt Nam) có trang không trả về 200."$'\n\n'"$table"$'\n'"Lần chạy: $run"
  fi
  exit 1
fi

if [ -n "$open" ]; then
  gh issue close "$open" \
    --comment "Mọi trang đã trả về 200 lúc $now (giờ Việt Nam)."$'\n\n'"$table"$'\n'"Lần chạy: $run"
fi
