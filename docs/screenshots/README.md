# Screenshots checklist

Save each PNG in this folder with exactly this name. The main README already links them.

| File | What to capture |
|---|---|
| `ci-backend-green.png` | GitHub → Actions → *Backend CI (PHP)* run with a green check |
| `ci-frontend-green.png` | *Frontend CI (Angular)* green run |
| `ci-integration-e2e-green.png` | *Integration & E2E* green run, with the E2E step log expanded (39 passed) |
| `docker-compose-ps.png` | Terminal: `docker compose ps` + `docker image ls 'airline/*'` |
| `ui-prediction-result.png` | Local UI showing a prediction result with counterfactual |
| `ec2-instance-details.png` | EC2 instance summary (type, AMI, running, public IP) |
| `security-group-inbound-rules.png` | Security group *Inbound rules* tab |
| `live-app-home.png` | Browser at `http://<EC2-IP>/` (IP visible) |
| `live-prediction-result.png` | Prediction made on the live EC2 app |
| `live-php-health.png` | Browser at `http://<EC2-IP>:8000/health` |
| `ansible-run-1.png` | Ansible PLAY RECAP, first run (changed=1) |
| `ansible-run-2.png` | Ansible PLAY RECAP, second run (changed=0) |
