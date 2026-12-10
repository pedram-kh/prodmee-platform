# PostgreSQL 16 and Valkey (Redis-compatible), private subnets only; sizes as staging (Q14).
#
# Production differs from staging: backups kept 14 days (the rollback window, Q15), a final snapshot
# on any replace, and the clean start (LEGACY-02 A3): before go-live only, the database can be rebuilt
# from the empty snapshot taken at C3 (`db_clean_start_snapshot`). Once `platform_live` is true the plan
# refuses both a clean start and turning deletion protection off; at go-live the runbook also deletes
# the empty snapshot, so there is nothing left to rebuild from.

resource "aws_db_subnet_group" "main" {
  name       = local.name
  subnet_ids = aws_subnet.private[*].id
}

resource "aws_db_parameter_group" "main" {
  name   = "${local.name}-pg16"
  family = "postgres16"
  parameter {
    name         = "rds.force_ssl"
    value        = "1"
    apply_method = "pending-reboot"
  }
}

# A clean start raises db_generation by one (with db_clean_start_snapshot set): this changes, and the
# database is replaced from the snapshot. Refused once the platform is live.
resource "terraform_data" "db_generation" {
  input = var.db_generation
  lifecycle {
    precondition {
      condition     = !var.platform_live || var.db_clean_start_snapshot == null
      error_message = "A clean start is refused: the platform is live."
    }
  }
}

resource "aws_db_instance" "main" {
  identifier                      = local.name
  engine                          = "postgres"
  engine_version                  = "16.16"
  instance_class                  = var.db_instance_class
  allocated_storage               = 20
  max_allocated_storage           = 100
  storage_type                    = "gp3"
  storage_encrypted               = true
  db_name                         = "prodmee"
  username                        = "prodmee"
  manage_master_user_password     = true
  snapshot_identifier             = var.db_clean_start_snapshot
  db_subnet_group_name            = aws_db_subnet_group.main.name
  vpc_security_group_ids          = [aws_security_group.db.id]
  parameter_group_name            = aws_db_parameter_group.main.name
  publicly_accessible             = false
  multi_az                        = false
  backup_retention_period         = 14
  backup_window                   = "02:00-03:00"
  maintenance_window              = "sun:03:30-sun:04:30"
  copy_tags_to_snapshot           = true
  deletion_protection             = var.db_deletion_protection
  skip_final_snapshot             = false
  final_snapshot_identifier       = "${local.name}-final-g${var.db_generation}"
  auto_minor_version_upgrade      = true
  performance_insights_enabled    = false
  enabled_cloudwatch_logs_exports = []
  apply_immediately               = false

  lifecycle {
    # The snapshot is read only when the instance is created: changing or clearing the variable never
    # replaces the database by itself. Only a new generation does (the clean start's one switch).
    ignore_changes       = [snapshot_identifier]
    replace_triggered_by = [terraform_data.db_generation]
    precondition {
      condition     = !(var.platform_live && var.db_clean_start_snapshot != null)
      error_message = "A clean start is refused: the platform is live (platform_live = true). Restore a backup instead (runbook 6)."
    }
    precondition {
      condition     = var.platform_live == false || var.db_deletion_protection
      error_message = "Deletion protection cannot be turned off once the platform is live."
    }
  }
}

resource "aws_elasticache_subnet_group" "main" {
  name       = local.name
  subnet_ids = aws_subnet.private[*].id
}

resource "aws_elasticache_replication_group" "main" {
  replication_group_id       = local.name
  description                = "Prodmee production queues and cache"
  engine                     = "valkey"
  engine_version             = "8.1"
  node_type                  = "cache.t4g.micro"
  num_cache_clusters         = 1
  automatic_failover_enabled = false
  port                       = 6379
  subnet_group_name          = aws_elasticache_subnet_group.main.name
  security_group_ids         = [aws_security_group.cache.id]
  at_rest_encryption_enabled = true
  transit_encryption_enabled = true
  snapshot_retention_limit   = 1
  maintenance_window         = "sun:04:30-sun:05:30"
  apply_immediately          = false
}
