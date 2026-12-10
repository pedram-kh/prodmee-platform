# Roles, all named prodmee-production-*.
# - execution: ECS pulls the image, writes logs, reads the secrets into the container.
# - task: the application itself: the files bucket; the handover bucket (the export in, the manifest
#   out); SES sending when mail_provider is ses; and, while `old_bucket_access`, a SEPARATE read-only
#   policy on the old bucket for `legacy:files-copy` (get and list only), removed after the rollback
#   window by setting old_bucket_access = false (runbook 6).
# No GitHub role of any kind (ruling B4, 2026-12-10): every production deploy is done by hand by the
# colleague (runbook 2.4), and Terraform is planned and applied by him only.

data "aws_iam_policy_document" "ecs_tasks_assume" {
  statement {
    actions = ["sts:AssumeRole"]
    principals {
      type        = "Service"
      identifiers = ["ecs-tasks.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "aws:SourceAccount"
      values   = [var.account_id]
    }
  }
}

resource "aws_iam_role" "execution" {
  name               = "${local.name}-ecs-execution"
  assume_role_policy = data.aws_iam_policy_document.ecs_tasks_assume.json
}

resource "aws_iam_role_policy_attachment" "execution_managed" {
  role       = aws_iam_role.execution.name
  policy_arn = "arn:aws:iam::aws:policy/service-role/AmazonECSTaskExecutionRolePolicy"
}

data "aws_iam_policy_document" "execution_secrets" {
  statement {
    actions   = ["secretsmanager:GetSecretValue"]
    resources = [aws_secretsmanager_secret.app.arn, aws_db_instance.main.master_user_secret[0].secret_arn]
  }
}

resource "aws_iam_role_policy" "execution_secrets" {
  name   = "secrets"
  role   = aws_iam_role.execution.id
  policy = data.aws_iam_policy_document.execution_secrets.json
}

resource "aws_iam_role" "task" {
  name               = "${local.name}-ecs-task"
  assume_role_policy = data.aws_iam_policy_document.ecs_tasks_assume.json
}

data "aws_iam_policy_document" "task" {
  statement {
    sid       = "FilesBucket"
    actions   = ["s3:ListBucket", "s3:ListBucketMultipartUploads", "s3:GetBucketLocation"]
    resources = [aws_s3_bucket.files.arn]
  }
  statement {
    sid = "FilesObjects"
    actions = [
      "s3:GetObject", "s3:PutObject", "s3:DeleteObject", "s3:GetObjectAttributes",
      "s3:AbortMultipartUpload", "s3:ListMultipartUploadParts",
    ]
    resources = ["${aws_s3_bucket.files.arn}/*"]
  }
  # LEGACY-02 A2: the import reads the export (exports/…) and writes the manifest (manifests/…).
  statement {
    sid       = "HandoverList"
    actions   = ["s3:ListBucket"]
    resources = [aws_s3_bucket.handover.arn]
  }
  statement {
    sid       = "HandoverRead"
    actions   = ["s3:GetObject"]
    resources = ["${aws_s3_bucket.handover.arn}/exports/*", "${aws_s3_bucket.handover.arn}/manifests/*"]
  }
  statement {
    sid       = "HandoverManifest"
    actions   = ["s3:PutObject"]
    resources = ["${aws_s3_bucket.handover.arn}/manifests/*"]
  }
  dynamic "statement" {
    for_each = var.mail_provider == "ses" ? [1] : []
    content {
      sid       = "SendMail"
      actions   = ["ses:SendEmail", "ses:SendRawEmail"]
      resources = [aws_sesv2_email_identity.domain[0].arn]
    }
  }
}

resource "aws_iam_role_policy" "task" {
  name   = "files"
  role   = aws_iam_role.task.id
  policy = data.aws_iam_policy_document.task.json
}

# The old platform's bucket: read only (get and list), its own policy so that removing it is one
# variable (LEGACY-02 B3). No put, delete, tag or ACL action on it, ever.
data "aws_iam_policy_document" "old_bucket_read" {
  statement {
    sid       = "OldBucketList"
    actions   = ["s3:ListBucket"]
    resources = ["arn:aws:s3:::${var.old_bucket_name}"]
  }
  statement {
    sid       = "OldBucketRead"
    actions   = ["s3:GetObject"]
    resources = ["arn:aws:s3:::${var.old_bucket_name}/*"]
  }
  dynamic "statement" {
    for_each = var.old_bucket_kms_key_arn == null ? [] : [1]
    content {
      sid       = "OldBucketDecrypt"
      actions   = ["kms:Decrypt"]
      resources = [var.old_bucket_kms_key_arn]
    }
  }
}

resource "aws_iam_role_policy" "old_bucket_read" {
  count  = var.old_bucket_access ? 1 : 0
  name   = "old-bucket-read"
  role   = aws_iam_role.task.id
  policy = data.aws_iam_policy_document.old_bucket_read.json
}
