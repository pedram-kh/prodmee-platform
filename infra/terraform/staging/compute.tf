# ECS Fargate (x86, Q4): api, worker (Horizon), scheduler (one always-on `schedule:work`, Q11), and a
# migrate task definition the deploy runs once. Terraform creates the services at ZERO tasks; the
# first deploy (S-02) registers the image's revisions and scales them. Later deploys are not undone
# by Terraform (ignore_changes).

resource "aws_ecs_cluster" "main" {
  name = local.name
  setting {
    name  = "containerInsights"
    value = "disabled"
  }
}

locals {
  web_origin = "https://${aws_cloudfront_distribution.main.domain_name}"
  image      = "${aws_ecr_repository.api.repository_url}:${var.image_tag}"

  environment = [
    { name = "APP_ENV", value = "staging" },
    { name = "APP_DEBUG", value = "false" },
    { name = "APP_URL", value = local.web_origin },
    { name = "WEB_URL", value = local.web_origin },
    { name = "LOG_CHANNEL", value = "stderr" },
    { name = "LOG_LEVEL", value = "info" },
    { name = "DB_CONNECTION", value = "pgsql" },
    { name = "DB_HOST", value = aws_db_instance.main.address },
    { name = "DB_PORT", value = "5432" },
    { name = "DB_DATABASE", value = "prodmee" },
    { name = "DB_USERNAME", value = "prodmee" },
    { name = "DB_SSLMODE", value = "require" },
    { name = "REDIS_HOST", value = "tls://${aws_elasticache_replication_group.main.primary_endpoint_address}" },
    { name = "REDIS_PORT", value = "6379" },
    { name = "QUEUE_CONNECTION", value = "redis" },
    { name = "CACHE_STORE", value = "redis" },
    { name = "SESSION_DRIVER", value = "array" },
    { name = "FILESYSTEM_DISK", value = "s3" },
    { name = "AWS_BUCKET", value = aws_s3_bucket.files.bucket },
    { name = "AWS_DEFAULT_REGION", value = local.region },
    # No mail on staging (R4): nothing leaves, nothing is written to a log (CH-005 review).
    { name = "MAIL_MAILER", value = "array" },
    { name = "MAIL_FROM_ADDRESS", value = "no-reply@staging.invalid" },
    { name = "MAIL_FROM_NAME", value = "Prodmee staging" },
    { name = "CORS_ALLOWED_ORIGINS", value = local.web_origin },
    # TD-010: forwarded headers are trusted only from the load balancer's subnets.
    { name = "TRUSTED_PROXIES", value = join(",", aws_subnet.private[*].cidr_block) },
    { name = "PENNANT_STORE", value = "database" },
  ]

  secrets = [
    { name = "APP_KEY", valueFrom = "${aws_secretsmanager_secret.app.arn}:APP_KEY::" },
    { name = "ANTHROPIC_API_KEY", valueFrom = "${aws_secretsmanager_secret.app.arn}:ANTHROPIC_API_KEY::" },
    { name = "AUTH_FIXED_CODE", valueFrom = "${aws_secretsmanager_secret.app.arn}:AUTH_FIXED_CODE::" },
    { name = "DB_PASSWORD", valueFrom = "${aws_db_instance.main.master_user_secret[0].secret_arn}:password::" },
  ]

  roles = {
    api       = { command = ["web"], cpu = 512, memory = 1024, port = true }
    worker    = { command = ["worker"], cpu = 512, memory = 1024, port = false }
    scheduler = { command = ["scheduler"], cpu = 256, memory = 512, port = false }
    migrate   = { command = ["migrate"], cpu = 256, memory = 512, port = false }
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
    environment  = local.environment
    secrets      = local.secrets
    stopTimeout  = 60
    portMappings = each.value.port ? [{ containerPort = 8080, protocol = "tcp" }] : []
    logConfiguration = {
      logDriver = "awslogs"
      options = {
        awslogs-group         = aws_cloudwatch_log_group.roles[each.key].name
        awslogs-region        = local.region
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

  # The scheduler never runs two at once (a task runs on one server only, but one is enough).
  deployment_maximum_percent         = each.key == "scheduler" ? 100 : 200
  deployment_minimum_healthy_percent = each.key == "scheduler" ? 0 : 100

  lifecycle {
    ignore_changes = [task_definition, desired_count]
  }

  depends_on = [aws_lb_listener.api]
}
