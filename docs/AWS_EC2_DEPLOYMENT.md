# AWS EC2 deployment: step by step

Follow these steps in order. Each step lists the **screenshot** to take for the
README evidence (save it in `docs/screenshots/` with the given name).

Time needed: about 45–60 minutes. Cost: a `t3.small` costs a few cents per hour.
**Stop the instance after grading.**

---

## 1. Launch the EC2 instance

1. Sign in to the AWS Console and open **EC2 → Instances → Launch instances**.
2. **Name:** `semester-research-devops`
3. **AMI:** *Ubuntu Server 24.04 LTS (HVM), SSD Volume Type*, 64-bit (x86).
4. **Instance type:** `t3.small` (2 vCPU, 2 GiB) is recommended.
   `t2.micro`/`t3.micro` (free tier, 1 GiB) also work if you add swap in step 4.
5. **Key pair:** *Create new key pair* → name `devops-key`, type RSA, format `.pem`
   → **Create**. The browser downloads `devops-key.pem`. Keep it safe.
6. **Network settings → Edit → Create security group**
   - Name: `semester-research-devops-sg`
   - Description: `Least-privilege rules for the research platform`
   - Inbound rules (delete anything else):

     | Type | Port | Source | Why |
     |---|---|---|---|
     | SSH | 22 | **My IP** | Admin access only from your computer |
     | HTTP | 80 | Anywhere-IPv4 (0.0.0.0/0) | Angular web app |
     | HTTPS | 443 | Anywhere-IPv4 (0.0.0.0/0) | Reserved for TLS |
     | Custom TCP | 8000 | Anywhere-IPv4 (0.0.0.0/0) | Direct PHP REST API |

     Port 5000 (ML service) is **not** opened: only the PHP container can reach it.
7. **Storage:** 20 GiB gp3.
8. Click **Launch instance**, open the instance and copy its **Public IPv4 address**
   (called `<EC2-IP>` below).

📸 `ec2-instance-details.png`: instance summary (type, AMI, state *Running*, public IP).
📸 `security-group-inbound-rules.png`: the *Inbound rules* tab of the security group.

## 2. Connect with SSH (from Windows PowerShell)

```powershell
cd $HOME\Downloads
# Windows OpenSSH refuses keys that other users can read:
icacls .\devops-key.pem /inheritance:r
icacls .\devops-key.pem /grant:r "$($env:USERNAME):(R)"
ssh -i .\devops-key.pem ubuntu@<EC2-IP>
```

Type `yes` when asked to trust the host.

## 3. Install Docker Engine and the Compose plugin

Run on the EC2 instance:

```bash
sudo apt-get update
sudo apt-get install -y ca-certificates curl git
sudo install -m 0755 -d /etc/apt/keyrings
sudo curl -fsSL https://download.docker.com/linux/ubuntu/gpg -o /etc/apt/keyrings/docker.asc
sudo chmod a+r /etc/apt/keyrings/docker.asc
echo "deb [arch=$(dpkg --print-architecture) signed-by=/etc/apt/keyrings/docker.asc] \
https://download.docker.com/linux/ubuntu $(. /etc/os-release && echo "$VERSION_CODENAME") stable" \
  | sudo tee /etc/apt/sources.list.d/docker.list > /dev/null
sudo apt-get update
sudo apt-get install -y docker-ce docker-ce-cli containerd.io docker-buildx-plugin docker-compose-plugin
sudo usermod -aG docker ubuntu
exit
```

Reconnect with SSH so the `docker` group applies, then check:

```bash
docker --version
docker compose version
```

📸 `ec2-docker-version.png`: terminal showing both versions.

## 4. (Only for 1 GiB instances) Add swap

The Angular and scikit-learn builds need more than 1 GiB of RAM:

```bash
sudo fallocate -l 2G /swapfile && sudo chmod 600 /swapfile
sudo mkswap /swapfile && sudo swapon /swapfile
echo '/swapfile none swap sw 0 0' | sudo tee -a /etc/fstab
```

## 5. Get the code and configure `.env`

Push the repository to GitHub first (see the main README), then:

```bash
git clone https://github.com/<your-username>/semester-research-devops.git
cd semester-research-devops
cp .env.example .env
nano .env
```

Change these lines in `.env` (use your real IP):

```ini
FRONTEND_PORT=80
BACKEND_PORT=8000
CORS_ALLOWED_ORIGINS=http://<EC2-IP>,http://localhost:8080
```

Save with `Ctrl+O`, `Enter`, `Ctrl+X`.

## 6. Build and start the stack (one command)

```bash
time docker compose up -d --build --wait
docker compose ps
docker image ls 'airline/*'
```

The first build takes several minutes. Note the `real` time for the paper.

📸 `ec2-compose-ps.png`: `docker compose ps` with all three containers *healthy*,
plus the image list showing the `v1.0.0` and `latest` tags.

## 7. Verify public access

On the instance:

```bash
curl -s http://localhost/api/health
FRONTEND_URL=http://localhost API_URL=http://localhost:8000 ORIGIN=http://<EC2-IP> \
  bash tests/e2e/e2e.sh        # needs jq: sudo apt-get install -y jq
```

From your own browser:

- `http://<EC2-IP>/`: the Angular app. Register, sign in, open a record, click
  **Use in prediction form**, then **Predict satisfaction**.
- `http://<EC2-IP>:8000/health`: PHP API JSON with `"ml_service":"up"`.
- `http://<EC2-IP>:8000/records?limit=3`: catalog JSON.

📸 `live-app-home.png`: the app in the browser with the EC2 IP visible in the address bar.
📸 `live-prediction-result.png`: a prediction result with the counterfactual.
📸 `live-history.png`: the account panel showing the saved prediction history.
📸 `live-php-health.png`: `http://<EC2-IP>:8000/health` JSON.

## 8. Run Ansible on the EC2 host

Ubuntu's `ansible` package already includes the `community.docker` collection:

```bash
sudo apt-get install -y ansible
cd ~/semester-research-devops/ansible
ansible-galaxy collection install -r requirements.yml
ansible-playbook install_monitoring.yml | tee output/ec2-run-1.txt
ansible-playbook install_monitoring.yml | tee output/ec2-run-2.txt   # idempotency: changed=0
```

📸 `ansible-run-1.png` and `ansible-run-2.png`: the `PLAY RECAP` of each run
(first run `changed>0`, second run `changed=0`).

## 9. Collect metrics for the paper (Table "AWS EC2 deployment metrics")

```bash
# warm restart time
docker compose down && time docker compose up -d --wait
# image sizes
docker image ls 'airline/*' --format '{{.Repository}}:{{.Tag}}  {{.Size}}'
# memory in use
docker stats --no-stream
# median predict latency over 20 calls
for i in $(seq 20); do
  curl -s -o /dev/null -w '%{time_total}\n' -X POST http://localhost/api/predict \
    -H 'Content-Type: application/json' -d @ml-service/test_payload.json
done | sort -n | sed -n '10p'
```

Write the numbers into `paper/main.tex` (Table `tab:ec2`) and the README.

## 10. (Optional) Automatic deployment from GitHub Actions

The `deploy` job in `integration-e2e.yml` runs only after every E2E assertion passes
on a push to `main`. To enable it, open **GitHub → Settings → Secrets and variables →
Actions → New repository secret** and add:

| Secret | Value |
|---|---|
| `EC2_HOST` | `<EC2-IP>` |
| `EC2_USER` | `ubuntu` |
| `EC2_SSH_KEY` | full contents of `devops-key.pem` |
| `EC2_APP_DIR` | `semester-research-devops` |

Also create an environment named `production` (**Settings → Environments**).
Without these secrets the deploy job still runs but skips with a warning.

GitHub-hosted runners connect from changing IPs. For automatic deployment, port 22 must
accept them (temporarily `0.0.0.0/0`, key-only login). Otherwise, deploy manually with
step 6 and keep SSH limited to *My IP*.

## 11. After grading

**EC2 → Instances → Instance state → Stop** (or *Terminate*) to avoid charges.
