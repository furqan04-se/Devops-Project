# Optional containerised Ansible control node (useful on Windows, where Ansible
# does not run natively). It talks to the host's Docker daemon through the
# mounted socket, so community.docker.docker can `docker exec` into containers.
#
#   docker build -t airline/ansible-control ansible
#   docker run --rm -v /var/run/docker.sock:/var/run/docker.sock -v "$PWD/ansible:/ansible" \
#     airline/ansible-control ansible-playbook install_monitoring.yml
FROM python:3.12-slim

COPY --from=docker:cli /usr/local/bin/docker /usr/local/bin/docker
COPY requirements.yml /tmp/requirements.yml
RUN pip install --no-cache-dir "ansible-core>=2.17,<2.19" \
 && ansible-galaxy collection install -r /tmp/requirements.yml -p /usr/share/ansible/collections

ENV ANSIBLE_CONFIG=/ansible/ansible.cfg
WORKDIR /ansible
