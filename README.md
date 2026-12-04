# Solr Indexing Configuration & Pipeline Scripts (`solr-indexing-config`)

This is a **standalone orphan branch** dedicated strictly to Solr 9.8.1 configuration, VuFind 11 SolrMarc field mappings, custom Java indexing tools, and automated reindex pipeline scripts Solr Servers.

> **IMPORTANT:** Do **not** merge this branch with `main` or `develop` (which hold the VuFind 11 web frontend). Target all Pull Requests for Solr indexing changes directly to `solr-indexing-config`.

## Tracked Files & Live Server Mapping

| Repository Path | Live Server Path | Purpose |
| :--- | :--- | :--- |
| `bin/solr-pipeline-biblio` | `/usr/local/bin/solr-pipeline-biblio` | Daily biblio cron wrapper (sanitize + shadow reindex) |
| `bin/marc-sanitize-biblio` | `/usr/local/bin/marc-sanitize-biblio` | Python biblio MARC sanitization script |
| `bin/solr-reindex-biblio` | `/usr/local/bin/solr-reindex-biblio` | Biblio shadow-core indexing & atomic core `SWAP` |
| `bin/solr-pipeline-authority` | `/usr/local/bin/solr-pipeline-authority` | Weekly authority cron wrapper |
| `bin/marc-sanitize-authority` | `/usr/local/bin/marc-sanitize-authority` | Python authority MARC sanitization script |
| `bin/solr-reindex-authority` | `/usr/local/bin/solr-reindex-authority` | Authority core clear, import & optimize script |
| `bin/solr-update-ufw` | `/usr/local/bin/solr-update-ufw` | Updates UFW firewall rules from `/etc/solr/whitelist.txt` |
| `bin/solr-fix-permission` | `/usr/local/bin/solr-fix-permission` | Resets file ownership and permissions for Solr/VuFind |
| `etc/default/solr.in.sh` | `/etc/default/solr.in.sh` | Solr JVM heap (`SOLR_HEAP`), GC flags, and service settings |
| `etc/solr/whitelist.txt` | `/etc/solr/whitelist.txt` | Allowed IP whitelist for port 8983 |
| `etc/cron.d/root-solr-crontab` | `crontab -l` (root) | Reference copy of daily (1 AM) and weekly (Sun 5 AM) schedules |
| `import/import.properties` | `/usr/local/vufind/import/import.properties` | Primary SolrMarc driver configuration (`biblio`) |
| `import/import_shadow.properties` | `/usr/local/vufind/import/import_shadow.properties` | Shadow-core SolrMarc driver configuration (`biblio_shadow`) |
| `import/marc_local.properties` | `/usr/local/vufind/import/marc_local.properties` | Custom Free Library MARC field mappings |
| `import/log4j.properties` | `/usr/local/vufind/import/log4j.properties` | SolrMarc logging configuration |
| `import/translation_maps/*` | `/usr/local/vufind/import/translation_maps/` | Custom `branch_map`, `collection_map`, and `format_map` files |
| `import/index_java/src/.../*.java` | `/usr/local/vufind/import/index_java/src/org/vufind/index/` | Custom Java indexing tools |
| `local/import/authority.properties` | `/usr/local/vufind/local/import/authority.properties` | Local override for authority SolrMarc driver configuration |
| `local/import/relators.properties` | `/usr/local/vufind/local/import/relators.properties` | Custom MARC relator role code mappings |
| `solr-conf/biblio/*` | `/var/solr/data/biblio/conf/` & `biblio_shadow/conf/` | Biblio core `schema.xml`, `solrconfig.xml`, and text dictionaries |
| `solr-conf/authority/*` | `/var/solr/data/authority/conf/` | Authority core `schema.xml` and `solrconfig.xml` |

## Standard Workflow

### 1. Editing via Pull Request (Recommended)
1. Check out `solr-indexing-config` locally (or via `git worktree add ../solr-indexing-config solr-indexing-config`).
2. Create a feature branch off `solr-indexing-config` (e.g., `git checkout -b feature/update-marc-mappings`).
3. Edit the target file(s), push your feature branch, and open a Pull Request with **`solr-indexing-config`** as the base branch.
