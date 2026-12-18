#!/usr/bin/env bash
set -euo pipefail

: "${AWS_INSTANCE_ID:?Missing AWS_INSTANCE_ID}"
: "${GITHUB_SHA:?Missing GITHUB_SHA}"
if [[ ! "$GITHUB_SHA" =~ ^[0-9a-f]{40}$ ]]; then
    echo "Expected a tested commit SHA." >&2
    exit 1
fi

remote_command="sudo -H -u ec2-user bash -c 'set -euo pipefail; cd \"\$HOME/crypto_tracker\"; git fetch origin master; git show \"$GITHUB_SHA:.github/scripts/deploy.sh\" | bash -s -- \"$GITHUB_SHA\"'"
parameters=$(jq -nc --arg command "$remote_command" \
    '{commands: [$command], executionTimeout: ["900"]}')
command_id=$(aws ssm send-command \
    --document-name AWS-RunShellScript \
    --instance-ids "$AWS_INSTANCE_ID" \
    --timeout-seconds 120 \
    --parameters "$parameters" \
    --query 'Command.CommandId' --output text)

for ((attempt = 0; attempt < 120; attempt++)); do
    status=$(aws ssm list-command-invocations \
        --command-id "$command_id" --instance-id "$AWS_INSTANCE_ID" \
        --query 'CommandInvocations[0].Status' --output text)
    case "$status" in
        Success)
            aws ssm get-command-invocation \
                --command-id "$command_id" --instance-id "$AWS_INSTANCE_ID" \
                --query 'StandardOutputContent' --output text
            exit 0
            ;;
        Failed|TimedOut|Cancelled|Cancelling)
            aws ssm get-command-invocation \
                --command-id "$command_id" --instance-id "$AWS_INSTANCE_ID" \
                --query 'StandardErrorContent' --output text >&2
            echo "Deployment failed with SSM status: $status" >&2
            exit 1
            ;;
        Pending|InProgress|Delayed|None)
            sleep 10
            ;;
        *)
            echo "Unexpected SSM status: $status" >&2
            exit 1
            ;;
    esac
done

echo "Timed out waiting for deployment; it may still be running on EC2. Check SSM before retrying." >&2
exit 1
