# ECS Fargate (x86), as staging: api, worker (Horizon), scheduler (one always-on `schedule:work`), and
# a migrate task definition run once per deploy. Terraform creates the services at ZERO tasks; the
# first deploy registers the image's revisions and scales them. Later deploys are not undone by
# Terraform (ignore_changes).
#
# Production differs from staging (B3):
# - APP_ENV production: the fixed sign-in code is refused at start (FixedCodeTest "(a) the application
#   refuses to start when the fixed code is set while the environment is production"); no
#   AUTH_FIXED_CODE is given.
# - Real mail: Postmark over SMTP (the server token as user and password) or SES (the task role).
# - TD-100: api, worker and scheduler sign in as the application user (`prodmee_app`, DML only, its
#   password in the app secret); only the migrate task uses the master user, whose RDS-managed
#   password is read when that task starts, so a master rotation never locks the app out.

resource "aws_ecs_cluster" "main" {
  name = local.name
  setting {
    name  = "containerInsights"
    value = "disabled"
  }
}

locals {
  cloudfront_origin = "https://${aws_cloudfront_distribution.main.domain_name}"
  domain_origin     = "https://${var.domain}"
  # The app's own links (sign-in mails, share links) use the domain from cutover C6 on.
  web_origin  = var.domain_live ? local.domain_origin : local.cloudfront_origin
  web_origins = [local.cloudfront_origin, local.domain_origin]
  image       = "${aws_ecr_repository.api.repository_url}:${var.image_tag}"

  mail = var.mail_provider == "postmark" ? [
    { name = "MAIL_MAILER", value = "smtp" },
    { name = "MAIL_HOST", value = "smtp.postmarkapp.com" },
    { name = "MAIL_PORT", value = "587" },
    { name = "MAIL_SCHEME", value = "smtp" },
    ] : [
    { name = "MAIL_MAILER", value = "ses" },
  ]
  mail_secrets = var.mail_provider == "postmark" ? [
    { name = "MAIL_USERNAME", valueFrom = "${aws_secretsmanager_secret.app.arn}:POSTMARK_SERVER_TOKEN::" },
    { name = "MAIL_PASSWORD", valueFrom = "${aws_secretsmanager_secret.app.arn}:POSTMARK_SERVER_TOKEN::" },
  ] : []

  environment = concat([
    { name = "APP_ENV", value = "production" },
    { name = "APP_DEBUG", value = "false" },
    { name = "APP_URL", value = local.web_origin },
    { name = "WEB_URL", value = local.web_origin },
    { name = "LOG_CHANNEL", value = "stderr" },
    { name = "LOG_LEVEL", value = "info" },
    { name = "DB_CONNECTION", value = "pgsql" },
    { name = "DB_HOST", value = aws_db_instance.main.address },
    { name = "DB_PORT", value = "5432" },
    { name = "DB_DATABASE", value = "prodmee" },
    { name = "DB_SSLMODE", value = "require" },
    { name = "REDIS_HOST", value = "tls://${aws_elasticache_replication_group.main.primary_endpoint_address}" },
    { name = "REDIS_PORT", value = "6379" },
    { name = "QUEUE_CONNECTION", value = "redis" },
    { name = "CACHE_STORE", value = "redis" },
    { name = "SESSION_DRIVER", value = "array" },
    { name = "FILESYSTEM_DISK", value = "s3" },
    { name = "AWS_BUCKET", value = aws_s3_bucket.files.bucket },
    { name = "AWS_DEFAULT_REGION", value = var.region },
    { name = "MAIL_FROM_ADDRESS", value = var.mail_from_address },
    { name = "MAIL_FROM_NAME", value = var.mail_from_name },
    { name = "CORS_ALLOWED_ORIGINS", value = join(",", local.web_origins) },
    # TD-010: forwarded headers are trusted only from the load balancer's subnets.
    { name = "TRUSTED_PROXIES", value = join(",", aws_subnet.private[*].cidr_block) },
    { name = "PENNANT_STORE", value = "database" },
  ], local.mail)

  app_secrets = concat([
    { name = "APP_KEY", valueFrom = "${aws_secretsmanager_secret.app.arn}:APP_KEY::" },
    { name = "ANTHROPIC_API_KEY", valueFrom = "${aws_secretsmanager_secret.app.arn}:ANTHROPIC_API_KEY::" },
  ], local.mail_secrets)

  # The application user (TD-100) for every role but migrate.
  app_database = {
    environment = [{ name = "DB_USERNAME", value = "prodmee_app" }]
    secrets     = [{ name = "DB_PASSWORD", valueFrom = "${aws_secretsmanager_secret.app.arn}:DB_APP_PASSWORD::" }]
  }
  # The master user, for migrations and `db:app-user` (which also reads DB_APP_PASSWORD to set it).
  migrate_database = {
    environment = [{ name = "DB_USERNAME", value = "prodmee" }]
    secrets = [
      { name = "DB_PASSWORD", valueFrom = "${aws_db_instance.main.master_user_secret[0].secret_arn}:password::" },
      { name = "DB_APP_PASSWORD", valueFrom = "${aws_secretsmanager_secret.app.arn}:DB_APP_PASSWORD::" },
    ]
  }

  roles = {
    api       = { command = ["web"], cpu = 512, memory = 1024, port = true, database = local.app_database }
    worker    = { command = ["worker"], cpu = 512, memory = 1024, port = false, database = local.app_database }
    scheduler = { command = ["scheduler"], cpu = 256, memory = 512, port = false, database = local.app_database }
    migrate   = { command = ["migrate"], cpu = 256, memory = 512, port = false, database = local.migrate_database }
  }
}

resource "aws_ecs_task_definition" "roles" {
  for_each                 = local.roles
  family                   = "${local.name}-${each.key}"
  requires_compatibilities = ["FARGATE"]
  network_mode             = "awsvpc"
  cpu                      = each.value.cpu
  memory                   = each.value.memory
  execution_role_arn       = aws_iam_role.execution.arn
  task_role_arn            = aws_iam_role.task.arn
  runtime_platform {
    operating_system_family = "LINUX"
    cpu_architecture        = "X86_64"
  }
  container_definitions = jsonencode([{
    name         = "app"
    image        = local.image
    essential    = true
    command      = each.value.command
    environment  = concat(local.environment, each.value.database.environment)
    secrets      = concat(local.app_secrets, each.value.database.secrets)
    stopTimeout  = 60
    portMappings = each.value.port ? [{ containerPort = 8080, protocol = "tcp" }] : []
    logConfiguration = {
      logDriver = "awslogs"
      options = {
        awslogs-group         = aws_cloudwatch_log_group.roles[each.key].name
        awslogs-region        = var.region
        awslogs-stream-prefix = each.key
      }
    }
  }])
}

resource "aws_ecs_service" "roles" {
  for_each               = { for k, v in local.roles : k => v if k != "migrate" }
  name                   = each.key
  cluster                = aws_ecs_cluster.main.id
  task_definition        = aws_ecs_task_definition.roles[each.key].arn
  desired_count          = 0
  launch_type            = "FARGATE"
  propagate_tags         = "SERVICE"
  enable_execute_command = false
  wait_for_steady_state  = false

  network_configuration {
    subnets          = aws_subnet.public[*].id
    security_groups  = [aws_security_group.tasks.id]
    assign_public_ip = true
  }

  dynamic "load_balancer" {
    for_each = each.key == "api" ? [1] : []
    content {
      target_group_arn = aws_lb_target_group.api.arn
      container_name   = "app"
      container_port   = 8080
    }
  }

  deployment_circuit_breaker {
    enable   = true
    rollback = true
  }

  deployment_maximum_percent         = each.key == "scheduler" ? 100 : 200
  deployment_minimum_healthy_percent = each.key == "scheduler" ? 0 : 100

  lifecycle {
    ignore_changes = [task_definition, desired_count]
  }

  depends_on = [aws_lb_listener.api]
}
