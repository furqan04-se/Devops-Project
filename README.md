# Airline Passenger Satisfaction: Multi-Technology DevOps & Reproducible Research Platform

[![Backend CI (PHP)](https://github.com/furqan04-se/Devops-Project/actions/workflows/backend-ci.yml/badge.svg)](../../actions/workflows/backend-ci.yml)
[![Frontend CI (Angular)](https://github.com/furqan04-se/Devops-Project/actions/workflows/frontend-ci.yml/badge.svg)](../../actions/workflows/frontend-ci.yml)
[![Integration & E2E](https://github.com/furqan04-se/Devops-Project/actions/workflows/integration-e2e.yml/badge.svg)](../../actions/workflows/integration-e2e.yml)

**Student:** Muhammad Furqan Rafique · BSSE-7A · Roll No. 232027 · Department of Creative Technologies
**Course:** DevOps Lab, Semester VII (Fall 2026). End-to-End Multi-Technology DevOps & Reproducible Research Capstone

A scikit-learn model predicts whether an airline passenger is satisfied and finds the
smallest actionable service change that would turn a dissatisfied passenger into a
satisfied one. It runs as three containers: a **Python/Flask ML service** behind a
**PHP 8.3 REST API** (users, record catalog, prediction history) with an **Angular 21**
UI. The platform is built and tested by three GitHub Actions pipelines, hosted on
**AWS EC2**, and configured with **Ansible**.

| Live demo | |
|---|---|
| Web app (AWS EC2, Sydney) | http://16.178.228.201/ |
| PHP API health | http://16.178.228.201:8000/health |
| Manuscript | [`paper/Journal_Manuscript.pdf`](paper/Journal_Manuscript.pdf) |

---

## Repository layout

```
Devops-Project/
├── backend-php/        PHP 8.3 REST API: Composer, PHPUnit, PHPStan, Dockerfile, .dockerignore
├── ml-service/         Python Flask inference microservice + trained model bundle
├── frontend/           Angular 21 UI (nginx), ESLint, Vitest unit tests, Dockerfile
├── dataset/            train.csv, sample input, data dictionary, catalog build script
├── ansible/            inventory.ini, install_monitoring.yml, ansible.cfg, control-node Dockerfile
├── tests/e2e/          e2e.sh: curl + jq end-to-end suite (used by integration-e2e.yml)
├── .github/workflows/
│   ├── backend-ci.yml        Pipeline 1: PHP build, php -l, PHPStan, PHPUnit, artifacts
│   ├── frontend-ci.yml       Pipeline 2: Angular lint, type check, unit tests, build
│   └── integration-e2e.yml   Pipeline 3: Docker Compose full-stack E2E gate → EC2 deploy
├── paper/              IEEE LaTeX manuscript (main.tex, references.bib) + Journal_Manuscript.pdf
├── docs/               AWS EC2 guide, screenshots, old pre-capstone workflows
├── compose.yaml        Three services on the custom bridge network airline-net
├── .env.example        Documented runtime configuration (no secrets)
└── README.md
```

---

## 1. Research contribution & dataset

**Title:** *Actionable Counterfactual Explanations for Airline Passenger Satisfaction:
A Reproducible, Containerized PHP–Angular–Python Research Platform*

**Problem statement.** Satisfaction classifiers reach high accuracy, but a prediction of
"dissatisfied" does not tell an airline *what to change*. We need, for each passenger
and each passenger segment, the cheapest actionable service improvement that would
change the outcome.

**Baseline paper.** `TODO: <Authors>, "<Title>", <Journal/Conference>, <Year>.`
(The approved semester baseline; also update `paper/references.bib → baseline`.)

**Novel contribution (approved).**
1. A `HistGradientBoostingClassifier` pipeline (median imputation, scaling, one-hot) for satisfaction prediction.
2. An **actionable counterfactual search** (`ml-service/counterfactuals.py`). Only levers an airline controls may change: the 14 service ratings (increase only) and flight delays (reduce to 0). It returns the cheapest single change, falling back to the cheapest pair, plus a per-lever *feature impact*.
3. A **segment-level analysis** (`ml-service/build_insights.py`) of which levers flip dissatisfied passengers, by type of travel × customer type.

**Dataset.** Kaggle *Airline Passenger Satisfaction* (T. J. Klein): 103,904 passengers,
22 features, binary label (43.3 % satisfied). Full data dictionary and preprocessing:
[`dataset/README.md`](dataset/README.md).

**Evaluation (held-out 20 %, 20,781 passengers)**

| Metric | Value |
|---|---|
| Accuracy | **0.9639** |
| F1-score (satisfied) | **0.9579** |
| Held-out passengers predicted dissatisfied | 12,004 |
| …fixable by a single actionable change | **99.8 %** |
| Top lever: in-flight Wi-Fi (flip rate / cheapest fix) | 98.3 % / 82.5 % (typically +2 rating points) |
| Loyal business travellers: online boarding / check-in flip rates | 88.3 % / 70.5 % |

Counterfactuals are model what-ifs, not causal evidence.

---

## 2. Multi-technology architecture

```
                 ┌──────────────────────── AWS EC2 (Ubuntu 24.04) ────────────────────────┐
                 │                     Docker bridge network: airline-net                  │
 Browser ──:80──►│  frontend            /api/*       backend-php        POST /predict     │
 (Angular SPA)   │  nginx + Angular  ───────────►    PHP 8.3 + Apache ─────────────────►   │
                 │  :80 (FRONTEND_PORT)  proxy       :80 → host :8000   ml-service :5000   │
                 │                                    │  SQLite volume   Flask + sklearn   │
 curl / Postman ─┼──:8000──────────────────────────►  │  (users, tokens, (not published)   │
                 │                                       predictions)                      │
                 └─────────────────────────────────────────────────────────────────────────┘
```

| Tier | Tech | Responsibility |
|---|---|---|
| `frontend` | Angular 21, nginx 1.29 (Alpine) | Prediction form, record catalog, login/register, history, insights chart. nginx serves the SPA and reverse-proxies `/api/*` to `backend-php` (same origin, no CORS needed in the browser). |
| `backend-php` | PHP 8.3, Apache, Composer, SQLite (PDO) | REST API: auth with hashed bearer tokens, record catalog, input validation, orchestration of the ML call, prediction history, CORS allow-list. |
| `ml-service` | Python 3.12, Flask, Gunicorn, scikit-learn | Loads `model_bundle.joblib`; `/predict` (prediction + counterfactual + feature impact), `/insights`, `/health`. Internal only. |

**Request flow for a prediction:** Angular `POST /api/predict` → nginx → PHP
(`PredictionController`) validates the 22 features (422 if invalid) → `POST
http://ml-service:5000/predict` over the bridge network → PHP adds
`satisfied_probability`, stores the result for the signed-in user, returns `prediction_id`.

**PHP REST API** (also reachable with an `/api` prefix):

| Method | Path | Auth | Description |
|---|---|---|---|
| GET | `/health` | – | PHP status + ML service reachability |
| POST | `/auth/register` | – | `{name, email, password}` → `201 {user, token}` |
| POST | `/auth/login` | – | `{email, password}` → `{user, token}` |
| GET | `/auth/me` | Bearer | Current user |
| POST | `/auth/logout` | Bearer | Revoke token |
| GET | `/records?limit&offset&satisfaction&class` | – | Paged catalog (200 real dataset rows) |
| GET | `/records/{id}` | – | Record with all 22 model features |
| POST | `/predict` | optional | 22 features, or `{record_id}`. Saved to history when signed in. |
| GET | `/predictions` | Bearer | My prediction history |
| GET | `/predictions/{id}` | Bearer | One saved prediction with its input |
| GET | `/insights` | – | Segment-level counterfactual insights |

**CORS.** `CORS_ALLOWED_ORIGINS` (comma-separated) lists the browser origins allowed to
call the API directly, for example `ng serve` on `:4200` or another host. Preflight
`OPTIONS` requests get `204`. Origins not on the list get no `Access-Control-Allow-Origin`
header.

---

## 3. Local & Docker Compose guide

### Prerequisites
Docker Desktop / Docker Engine 24+ with the Compose plugin. For non-Docker development:
PHP 8.3 + Composer, Node.js 22, Python 3.12.

### Run everything with Docker Compose (one command)

```bash
cp .env.example .env               # adjust ports/origins if needed
docker compose up -d --build       # builds and starts ml-service, backend-php, frontend
docker compose ps                  # all three should be "healthy"
```

| URL | What |
|---|---|
| http://localhost:8080 | Angular UI |
| http://localhost:8000/health | PHP API |
| http://localhost:8080/api/records | PHP API through the nginx proxy |

Run the end-to-end suite against the running stack (needs `bash`, `curl`, `jq`):

```bash
bash tests/e2e/e2e.sh
# Windows without jq: run it from a container on the compose network
docker run --rm --network airline-net -v "$PWD:/repo" -w /repo alpine:3.20 sh -c \
  "apk add -q bash curl jq && FRONTEND_URL=http://frontend API_URL=http://backend-php bash tests/e2e/e2e.sh"
```

Stop: `docker compose down` (add `-v` to delete the SQLite volume).

**Images and tags.** Every build tags each image with the semantic version and `latest`:

```
airline/frontend:v1.0.0      airline/frontend:latest
airline/backend-php:v1.0.0   airline/backend-php:latest
airline/ml-service:v1.0.0    airline/ml-service:latest
```

Change `IMAGE_TAG` / `APP_VERSION` in `.env` to cut a new version.

**Environment variables** (`.env.example`):

| Variable | Default | Used by |
|---|---|---|
| `IMAGE_NAMESPACE`, `IMAGE_TAG`, `APP_VERSION` | `airline`, `v1.0.0`, `1.0.0` | image names/tags, `/health` version |
| `FRONTEND_PORT` | `8080` (use `80` on EC2) | published UI port |
| `BACKEND_PORT` | `8000` | published PHP API port |
| `ML_SERVICE_URL` | `http://ml-service:5000` | PHP → ML calls |
| `ML_TIMEOUT_SECONDS` | `30` | PHP → ML timeout |
| `DB_DSN` | `sqlite:/var/www/storage/app.sqlite` | PHP database (named volume) |
| `CORS_ALLOWED_ORIGINS` | `http://localhost:8080,http://localhost:4200` | PHP CORS allow-list |
| `TOKEN_TTL_SECONDS` | `86400` | login token lifetime |

### Run each tier without Docker

```bash
# ML service (port 5000)
cd ml-service && python -m venv .venv && . .venv/bin/activate
pip install -r requirements.txt && python app.py

# PHP API (port 8000), in another terminal
cd backend-php && composer install
ML_SERVICE_URL=http://127.0.0.1:5000 DB_DSN=sqlite:storage/app.sqlite php -S 127.0.0.1:8000 -t public

# Angular (port 4200; proxies /api to :8000), in another terminal
cd frontend && npm ci && npm start
```

### Tests and quality checks

```bash
cd backend-php && composer lint && composer stan && composer test   # php -l, PHPStan L8, PHPUnit
cd frontend && npm run lint && npm run typecheck && npm run test:ci  # ESLint, tsc, Vitest
python -m pytest -q ml-service/tests                                 # ML service tests
```

---

## 4. Decoupled & combined CI/CD evidence

| # | Workflow | Triggers | Jobs / steps |
|---|---|---|---|
| 1 | [`backend-ci.yml`](.github/workflows/backend-ci.yml) | changes under `backend-php/**` only | checkout → setup PHP 8.3 → `composer validate` → `composer install` → `php -l` → PHPStan (level 8) → PHPUnit (26 tests, JUnit report) → package + upload artifact → Docker build `v1.0.0`/`latest` |
| 2 | [`frontend-ci.yml`](.github/workflows/frontend-ci.yml) | changes under `frontend/**` only | checkout → setup Node 22 → `npm ci` → ESLint (angular-eslint) → `tsc` type check → Vitest (19 tests) → production build → upload bundle → Docker build |
| 3 | [`integration-e2e.yml`](.github/workflows/integration-e2e.yml) | push/PR to `main`, `develop` | `cp .env.example .env` → `docker compose build` → `docker compose up -d --wait` → `tests/e2e/e2e.sh` (curl + jq, 39 assertions) → logs on failure → `down -v`. **`deploy` job `needs: e2e`**: it reaches EC2 only if every assertion passed. |

**Failure isolation.** Pipelines 1 and 2 use `paths:` filters, so a backend-only change
never starts the frontend pipeline (and vice versa). A failing PHPUnit run is reported
only on *Backend CI*.

**Branching.** `main` (released, deploys), `develop` (integration), `feature/*`
(one per change, merged into `develop` with `--no-ff`, then `develop` → `main`).

**E2E coverage** (`tests/e2e/e2e.sh`): UI served, PHP health, PHP → ML over the Docker
network, nginx proxy, CORS preflight and rejection, register / duplicate / wrong
password / login / me, record list and details / 404, anonymous and signed-in
inference with counterfactuals, PHP validation (422) and ML validation (400) pass-through,
history list and details / 401, insights, logout and token revocation.

**Screenshots** (add after pushing to GitHub):

| Evidence | Screenshot |
|---|---|
| Backend CI green | ![Backend CI](evidence/ci-backend-green.png) |
| Frontend CI green | ![Frontend CI](evidence/ci-frontend-green.png) |
| Records catalog served by PHP | ![Records](evidence/ui-records-catalog.png) |

Local verification log: [`docs/local-verification.md`](docs/local-verification.md).

---

## 5. AWS EC2 & Ansible proof of work

Full walkthrough: **[`docs/AWS_EC2_DEPLOYMENT.md`](docs/AWS_EC2_DEPLOYMENT.md)**.

**EC2 instance**

| Item | Value |
|---|---|
| Region / AZ | ap-southeast-2 (Sydney) / ap-southeast-2b |
| Instance type | t3.micro (2 vCPU, 1 GiB RAM + 2 GiB swap) |
| AMI | Ubuntu Server 24.04 LTS |
| Storage | 20 GiB gp3 |
| Public IPv4 | 16.178.228.201 |
| Docker / Compose | Docker 29.10.2 / Compose plugin 5.8.1 |

**Deployment metrics (measured on EC2)**

| Metric | Value |
|---|---|
| Cold build + start of all 3 tiers (`time docker compose up -d --build --wait`) | 2 min 8 s |
| Image sizes: frontend / backend-php / ml-service | 93.1 MB / 713 MB / 683 MB |
| Ansible run 1 / run 2 | 13.5 s (changed=1 per container) / 2.5 s (changed=0) |

**Security group inbound rules (least privilege)**

| Port | Protocol | Source | Purpose |
|---|---|---|---|
| 22 | TCP | My IP only | SSH administration |
| 80 | TCP | 0.0.0.0/0 | Angular web app |
| 443 | TCP | 0.0.0.0/0 | HTTPS (reserved) |
| 8000 | TCP | 0.0.0.0/0 | PHP REST API |

The ML service port 5000 is **not** exposed.

| Evidence | Screenshot |
|---|---|
| EC2 instance running | ![EC2](evidence/ec2-instances-list.png) |
| Docker Engine + Compose installed on EC2 | ![Docker install](evidence/ec2-docker-install.png) |
| `docker compose up --build` on EC2 (images built, v1.0.0 + latest) | ![Build](evidence/ec2-compose-build.png) |
| `docker compose ps`: 3 healthy containers, image tags | ![compose ps](evidence/ec2-compose-ps.png) |
| Security group inbound rules | ![SG](evidence/security-group-inbound-rules.png) |
| Live app on the public IP | ![Live app](evidence/live-app-home.png) |
| Live records catalog + prediction form | ![Live records](evidence/live-records-catalog.png) |
| Live prediction result with counterfactual | ![Live prediction](evidence/live-prediction-result.png) |
| Result saved to history (prediction #3) | ![Saved](evidence/live-prediction-saved.png) |
| Signed-in user's prediction history | ![History](evidence/live-history.png) |
| Live research insights | ![Insights](evidence/live-research-insights.png) |
| PHP API health on the public IP | ![Live health](evidence/live-php-health.png) |

### Ansible

- [`ansible/inventory.ini`](ansible/inventory.ini): the three running containers, `ansible_connection=community.docker.docker`.
- [`ansible/install_monitoring.yml`](ansible/install_monitoring.yml): detects `apt` (Debian: PHP, ML) or `apk` (Alpine: nginx), installs **curl** and **net-tools** only where missing, then verifies them by curling each service's health URL and listing ports with `netstat`. It uses `raw`, so the containers need no Python. It is idempotent: the second run reports `changed=0`.

```bash
cd ansible
ansible-galaxy collection install -r requirements.yml
ansible-playbook install_monitoring.yml          # run 1: changed=1 per container
ansible-playbook install_monitoring.yml          # run 2: changed=0 (idempotent)

# Windows / no local Ansible: containerised control node
docker build -t airline/ansible-control ansible
docker run --rm -v /var/run/docker.sock:/var/run/docker.sock -v "$PWD/ansible:/ansible" \
  airline/ansible-control ansible-playbook install_monitoring.yml
```

Local run output: [`ansible/output/local-run-1.txt`](ansible/output/local-run-1.txt),
[`ansible/output/local-run-2.txt`](ansible/output/local-run-2.txt).

| Evidence | Screenshot |
|---|---|
| Ansible installed on EC2 | ![Ansible install](evidence/ansible-install-ec2.png) |
| Run 1 tasks (apk on Alpine, apt on Debian) | ![Ansible tasks](evidence/ansible-run-1-tasks.png) |
| Ansible run 1 (installs, changed=1) | ![Ansible 1](evidence/ansible-run-1.png) |
| Ansible run 2 (idempotent, changed=0) | ![Ansible 2](evidence/ansible-run-2.png) |

Packages installed at runtime live in the container's writable layer. Recreating a
container (`docker compose up --build`) removes them, so run the playbook again after
each deployment.

---

## 6. Research manuscript & citation

- LaTeX source (IEEE `IEEEtran` journal template): [`paper/main.tex`](paper/main.tex), [`paper/references.bib`](paper/references.bib)
- Compiled PDF: **[`paper/Journal_Manuscript.pdf`](paper/Journal_Manuscript.pdf)**
- The manuscript includes the section *System Architecture, DevOps Pipeline & Reproducibility*.
- Target journal: `TODO: e.g. IEEE Access`

```bibtex
@article{rafique2026airline,
  author  = {Rafique, Muhammad Furqan},
  title   = {Actionable Counterfactual Explanations for Airline Passenger Satisfaction:
             A Reproducible, Containerized PHP--Angular--Python Research Platform},
  journal = {TODO: target journal},
  year    = {2026},
  note    = {Code and data: https://github.com/furqan04-se/Devops-Project}
}
```

---

*Research/teaching prototype. Counterfactual recommendations are model what-ifs, not causal claims.*
