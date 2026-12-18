# Local verification record

Run on the development machine (Windows 11, Docker Desktop 29) before pushing.
These outputs back the CI evidence in the README; the screenshots are taken from
GitHub Actions and EC2.

## Unit tests and static analysis

| Tier | Command | Result |
|---|---|---|
| PHP | `php -l` on all files | no syntax errors |
| PHP | `phpstan analyse` (level 8) | **0 errors** |
| PHP | `phpunit` | **26 tests, 68 assertions, OK** |
| PHP | `composer validate --strict` | valid |
| Angular | `ng lint` (angular-eslint) | all files pass |
| Angular | `tsc --noEmit` (app + specs) | 0 errors |
| Angular | `ng test --watch=false` (Vitest) | **7 files, 19 tests passed** |
| Angular | `ng build --configuration production` | OK, 334 kB initial (87 kB gzipped) |
| ML | `pytest ml-service/tests` | **9 passed** |
| Workflows | `actionlint` (with shellcheck) | 0 findings |

## `docker compose up -d --build --wait`

```
NAME                  IMAGE                        STATUS                   PORTS
airline-backend-php   airline/backend-php:v1.0.0   Up 6 minutes (healthy)   0.0.0.0:8000->80/tcp, [::]:8000->80/tcp
airline-frontend      airline/frontend:v1.0.0      Up 6 minutes (healthy)   0.0.0.0:8080->80/tcp, [::]:8080->80/tcp
airline-ml-service    airline/ml-service:v1.0.0    Up 4 minutes (healthy)   5000/tcp
```

```
REPOSITORY                TAG       SIZE
airline/frontend          latest    93.1MB
airline/frontend          v1.0.0    93.1MB
airline/backend-php       latest    747MB
airline/backend-php       v1.0.0    747MB
airline/ml-service        latest    682MB
airline/ml-service        v1.0.0    682MB
```

## End-to-end suite (`tests/e2e/e2e.sh`)

```
Frontend: http://frontend   PHP API: http://backend-php   Origin: http://localhost:8080

== 1. Services are up
  PASS Angular UI is served by nginx (HTTP 200)
  PASS index.html contains <app-root>
  PASS PHP /health (HTTP 200)
  PASS PHP reports status ok
  PASS PHP reaches ml-service over the Docker network (22 features)
  PASS nginx /api proxy reaches PHP (HTTP 200)

== 2. CORS
  PASS Preflight from allowed origin (HTTP 204)
  PASS Preflight echoes allowed origin
  PASS Disallowed origin gets no Access-Control-Allow-Origin

== 3. User registration and login
  PASS Register new user (HTTP 201)
  PASS Register returns a bearer token
  PASS Duplicate registration is rejected (HTTP 409)
  PASS Login with wrong password is rejected (HTTP 401)
  PASS Login with correct password (HTTP 200)
  PASS GET /auth/me with token (HTTP 200)
  PASS /auth/me returns the logged-in user

== 4. Record catalog
  PASS List records (HTTP 200)
  PASS Catalog has 200 records, page of 5
  PASS Record details for id 70172 (HTTP 200)
  PASS Details contain all 22 model features
  PASS Unknown record returns 404 (HTTP 404)

== 5. Research inference through PHP -> ML service
  PASS Anonymous prediction from feature payload (HTTP 200)
  PASS Model returns class and probabilities
  PASS Counterfactual explanation is present
  PASS Anonymous prediction is not saved
  PASS Signed-in prediction for catalog record (HTTP 200)
  PASS Result is saved and gets a prediction_id
  PASS Saved result references the record
  PASS PHP rejects payload with a missing feature (HTTP 422)
  PASS ML service validation error (age < 7) passes through PHP (HTTP 400)

== 6. Result submission history
  PASS List my predictions (HTTP 200)
  PASS History contains the submitted prediction
  PASS Prediction details (HTTP 200)
  PASS Stored prediction keeps its input features
  PASS History requires authentication (HTTP 401)

== 7. Research insights
  PASS Dataset-wide counterfactual insights (HTTP 200)
  PASS Insights include groups and model accuracy > 0.9

== 8. Logout
  PASS Logout (HTTP 204)
  PASS Token is revoked after logout (HTTP 401)

Result: 39 passed, 0 failed
```

**Negative check (the gate really blocks):** with `airline-ml-service` stopped, the same
suite reported 8+ failures and exited with code 1. In `integration-e2e.yml` that
fails the `e2e` job, so the `deploy` job (`needs: e2e`) does not run.

## Ansible

- Run 1: [`ansible/output/local-run-1.txt`](../ansible/output/local-run-1.txt). `changed=1` on each container (curl + net-tools installed through apk/apt).
- Run 2: [`ansible/output/local-run-2.txt`](../ansible/output/local-run-2.txt). `changed=0` on each container (idempotent).
