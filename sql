für das terminal "select setzten"
mysql -u root -p dbs_cms_oop -e " "
mysql -u root -p -h 127.0.0.1 dbs_cms_oop -e " "
mysql -u root -p -h 127.0.0.1 dbs_cms_oop -e "SHOW CREATE TABLE page\G SHOW CREATE TABLE page_config\G"

INSERT INTO page_config (
    page_config_uuid,
    idx,
    fk_page_uuid,
    fk_page_slug,
    fk_plugin_uuid,
    plugin_content_uuid,
    content_label
) VALUES (
    'a4f3b6e0-1472-11f1-999c-c26cf33f6ee7',
    1,
    '73a6d8c6-7bf6-11f0-be30-c26cf33f6ee6',
    'header-editor',
    '6d5d9fae-1124-11f1-8ae1-c26cf33f6ee7',
    '9721c844-1447-11f1-999c-c26cf33f6ee7',
    'Admin Header Image Editor'
);

fehler behebung  wenn slug vorhanden ist, dann auf null setzen und neu anlegen
SELECT

    nav_uuid,

    parent_id,

    fk_page_uuid,

    seo_slug,

    fk_translation_placeholder

FROM navigation

WHERE seo_slug IN ('unternehmen', 'login-area');



UPDATE navigation

SET seo_slug = NULL

WHERE nav_uuid IN (

    'd75caa78-c811-11f0-be71-c26cf33f6ee6',

    '86a9265a-8df7-11f0-b8ad-c26cf33f6ee6'

);

vergleicht page mit page_css

SELECT

    r.page_uuid,

    p.slug AS page_slug,

    p.name AS page_name,

    r.page_css_uuid,

    r.sort_order,

    r.Label

FROM page_css_relation r

LEFT JOIN page p

    ON r.page_uuid COLLATE utf8mb4_unicode_ci

     = p.page_uuid COLLATE utf8mb4_unicode_ci

ORDER BY p.slug, r.sort_order;
