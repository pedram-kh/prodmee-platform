output "web_origin" {
  description = "The staging address (Q2: the plain CloudFront address)"
  value       = local.web_origin
}

output "distribution_id" {
  value = aws_cloudfront_distribution.main.id
}

output "ecr_repository" {
  value = aws_ecr_repository.api.repository_url
}

output "cluster" {
  value = aws_ecs_cluster.main.name
}

output "task_subnets" {
  value = aws_subnet.public[*].id
}

output "task_security_group" {
  value = aws_security_group.tasks.id
}

output "web_bucket" {
  value = aws_s3_bucket.web.bucket
}

output "files_bucket" {
  value = aws_s3_bucket.files.bucket
}

output "storage_origin" {
  value = local.storage_origin
}

output "app_secret" {
  description = "Pedram enters APP_KEY, ANTHROPIC_API_KEY and AUTH_FIXED_CODE here (runbook)"
  value       = aws_secretsmanager_secret.app.name
}

output "github_deploy_role" {
  value = aws_iam_role.github_deploy.arn
}

output "github_plan_role" {
  value = aws_iam_role.github_plan.arn
}
