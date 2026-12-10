output "cloudfront_address" {
  description = "The platform's temporary address until cutover C6 (the rehearsal is walked here)."
  value       = local.cloudfront_origin
}

output "cloudfront_domain_for_dns" {
  description = "At C6 the domain's DNS points here (a CNAME, or an alias/ANAME at the apex)."
  value       = aws_cloudfront_distribution.main.domain_name
}

output "web_origin" {
  description = "The origin the app's links use now (CloudFront before C6, the domain after)."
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
  value = join(",", aws_subnet.public[*].id)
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

output "handover_bucket" {
  description = "The export goes to s3://<this>/exports/<suffix>/; the manifest comes back under manifests/."
  value       = aws_s3_bucket.handover.bucket
}

output "storage_origin" {
  value = local.storage_origin
}

output "app_secret" {
  description = "A person enters APP_KEY, ANTHROPIC_API_KEY, DB_APP_PASSWORD and (Postmark) POSTMARK_SERVER_TOKEN here (runbook 2.4)."
  value       = aws_secretsmanager_secret.app.name
}

output "database_identifier" {
  value = aws_db_instance.main.identifier
}

output "ses_dkim_records" {
  description = "With mail_provider = ses: the three CNAME records to add to the domain's DNS (name -> value)."
  value = var.mail_provider == "ses" ? {
    for t in aws_sesv2_email_identity.domain[0].dkim_signing_attributes[0].tokens :
    "${t}._domainkey.${split("@", var.mail_from_address)[1]}" => "${t}.dkim.amazonses.com"
  } : {}
}
