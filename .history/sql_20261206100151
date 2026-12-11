für das terminal "select setzten"
mysql -u root -p -h 127.0.0.1 dbs_cms_oop -e " "
mysql -u root -p -h 127.0.0.1 dbs_cms_oop -e "SHOW CREATE TABLE page\G SHOW CREATE TABLE page_config\G"
mysql dbs_cms_oop -e " " anfragen ohne paasword

set -o pipefail

mkdir -p ~/db_backups

BACKUP="$HOME/db_backups/dbs_cms_oop_$(date +%F_%H-%M-%S).sql.gz"

TEMP="${BACKUP}.tmp"

mysqldump \

  --single-transaction \

  --routines \

  --triggers \

  --events \

  --default-character-set=utf8mb4 \

  -u root -p \

  -h 127.0.0.1 \

  dbs_cms_oop | gzip > "$TEMP" \

&& gzip -t "$TEMP" \

&& mv "$TEMP" "$BACKUP" \

&& echo "Backup erfolgreich erstellt:" \

&& ls -lh "$BACKUP"
