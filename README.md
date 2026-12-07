# Solr Indexing Configuration & Pipeline Scripts 

This is a **standalone orphan branch** dedicated strictly to Solr 9.8.1 configuration, VuFind 11 SolrMarc field mappings, custom Java indexing tools, and automated reindex pipeline scripts for Solr servers.

> **IMPORTANT:** Do **not** merge this branch with `master` or `develop` (which hold the VuFind 11 web frontend). Target all Pull Requests for Solr indexing changes directly to `solr-indexing-config`.

## Directory Structure & Live Server Mapping

All tracked files mirror the server's root filesystem (`/`) 1-to-1, ordered below by indexing priority:

### 1. Core Solr Schemas & Dictionaries (Highest Impact)

| Repository Path | Live Server Path | Purpose |
| :--- | :--- | :--- |
| `var/solr/data/biblio/conf/*` | `/var/solr/data/biblio/conf/` & `/var/solr/data/biblio_shadow/conf/` | Biblio core `schema.xml`, `solrconfig.xml`, `protwords.txt`, `synonyms.txt`, `stopwords.txt`, and `elevate.xml` |
| `var/solr/data/authority/conf/*` | `/var/solr/data/authority/conf/` | Authority core `schema.xml` and `solrconfig.xml` |

> **Note on `core.properties`:** Runtime `core.properties` files in `/var/solr/data/` (`biblio`, `biblio_shadow`, `authority`) are intentionally untracked because Solr dynamically rewrites them during atomic core swaps. If accidentally deleted, recreate with `echo "name=<core_name>" > /var/solr/data/<core_name>/core.properties` and reset permissions.

### 2. VuFind SolrMarc Mappings & Custom Java Tools

| Repository Path | Live Server Path | Purpose |
| :--- | :--- | :--- |
| `usr/local/vufind/import/marc_local.properties` | `/usr/local/vufind/import/marc_local.properties` | Custom Free Library MARC field mappings |
| `usr/local/vufind/import/translation_maps/*` | `/usr/local/vufind/import/translation_maps/` | Custom `branch_map`, `collection_map`, and `format_map` files |
| `usr/local/vufind/import/index_java/src/.../*.java` | `/usr/local/vufind/import/index_java/src/org/vufind/index/` | Custom Java indexing tools (`CallNumberTools`, `CatkeyTools`, `CollectionTools`, `FormatTools`, `LocationTools`) |
| `usr/local/vufind/import/import.properties` | `/usr/local/vufind/import/import.properties` | Primary SolrMarc driver configuration (`biblio`) |
| `usr/local/vufind/import/import_shadow.properties` | `/usr/local/vufind/import/import_shadow.properties` | Shadow-core SolrMarc driver configuration (`biblio_shadow`) |
| `usr/local/vufind/local/import/authority.properties` | `/usr/local/vufind/local/import/authority.properties` | Local override for authority SolrMarc driver configuration |
| `usr/local/vufind/local/import/relators.properties` | `/usr/local/vufind/local/import/relators.properties` | Custom MARC relator role code mappings |
| `usr/local/vufind/import/log4j.properties` | `/usr/local/vufind/import/log4j.properties` | SolrMarc logging configuration |

### 3. Reindex & Automation Scripts

| Repository Path | Live Server Path | Purpose |
| :--- | :--- | :--- |
| `usr/local/bin/solr-deploy-conf` | `/usr/local/bin/solr-deploy-conf` | Deploys Git-tracked config files to `/` and syncs `biblio_shadow` |
| `usr/local/bin/solr-pipeline-biblio` | `/usr/local/bin/solr-pipeline-biblio` | Daily biblio cron wrapper (sanitize + shadow reindex) |
| `usr/local/bin/marc-sanitize-biblio` | `/usr/local/bin/marc-sanitize-biblio` | Python biblio MARC sanitization script |
| `usr/local/bin/solr-reindex-biblio` | `/usr/local/bin/solr-reindex-biblio` | Biblio shadow-core indexing & atomic core `SWAP` |
| `usr/local/bin/solr-pipeline-authority` | `/usr/local/bin/solr-pipeline-authority` | Weekly authority cron wrapper |
| `usr/local/bin/marc-sanitize-authority` | `/usr/local/bin/marc-sanitize-authority` | Python authority MARC sanitization script |
| `usr/local/bin/solr-reindex-authority` | `/usr/local/bin/solr-reindex-authority` | Authority core clear, import & optimize script |
| `usr/local/bin/solr-fix-permission` | `/usr/local/bin/solr-fix-permission` | Resets file ownership and permissions for Solr/VuFind |
| `usr/local/bin/solr-update-ufw` | `/usr/local/bin/solr-update-ufw` | Updates UFW firewall rules from `/etc/solr/whitelist.txt` |

### 4. System, JVM & Cron Configuration

| Repository Path | Live Server Path | Purpose |
| :--- | :--- | :--- |
| `etc/default/solr.in.sh.example` | `/etc/default/solr.in.sh` | Solr JVM heap (`SOLR_HEAP`), GC flags, and service settings |
| `etc/root-solr-crontab.example` | `crontab -l` (root) | Reference copy of daily (1 AM) and weekly (Sun 5 AM) schedules (`crontab etc/root-solr-crontab.example`) |
| `etc/solr/whitelist.txt.example` | `/etc/solr/whitelist.txt` | Template for allowed IP whitelist on port 8983 |

## Standard Workflow

### 1. Editing via Pull Request (Recommended)
1. Check out `solr-indexing-config` locally (or via `git worktree add ../solr-indexing-config solr-indexing-config`).
2. Create a feature branch off `solr-indexing-config` (e.g., `git checkout -b feature/update-marc-mappings`).
3. Edit the target file(s), push your feature branch, and open a Pull Request with **`solr-indexing-config`** as the base branch.

### 2. Deploying to the Solr Server
1. Pull the latest changes into `/opt/solr-indexing-config`:
   ```bash
   cd /opt/solr-indexing-config && git pull origin solr-indexing-config
   ```
2. Run the deployment script to copy all tracked files to their live paths (and mirror `biblio/conf/` to `biblio_shadow/conf/`):
   ```bash
   /usr/local/bin/solr-deploy-conf
   ```
3. Reload affected Solr cores or run a reindex if `schema.xml`, `protwords.txt`, or MARC mappings were updated.
