# The files bucket (private, versioned; CORS for the platform's origins only, TD-007), the web bucket
# (private; read only by CloudFront) and the handover bucket (LEGACY-02 A2: the export in, the manifest
# out; private, encrypted, emptied by the runbook and by a 7-day expiry).

resource "aws_s3_bucket" "files" {
  bucket = "${local.name}-files-${var.account_id}"
}

resource "aws_s3_bucket" "web" {
  bucket = "${local.name}-web-${var.account_id}"
}

resource "aws_s3_bucket" "handover" {
  bucket = "${local.name}-handover-${var.account_id}"
}

resource "aws_s3_bucket_versioning" "files" {
  bucket = aws_s3_bucket.files.id
  versioning_configuration {
    status = "Enabled"
  }
}

resource "aws_s3_bucket_server_side_encryption_configuration" "buckets" {
  for_each = { files = aws_s3_bucket.files.id, web = aws_s3_bucket.web.id, handover = aws_s3_bucket.handover.id }
  bucket   = each.value
  rule {
    apply_server_side_encryption_by_default {
      sse_algorithm = "AES256"
    }
  }
}

resource "aws_s3_bucket_public_access_block" "buckets" {
  for_each                = { files = aws_s3_bucket.files.id, web = aws_s3_bucket.web.id, handover = aws_s3_bucket.handover.id }
  bucket                  = each.value
  block_public_acls       = true
  block_public_policy     = true
  ignore_public_acls      = true
  restrict_public_buckets = true
}

resource "aws_s3_bucket_ownership_controls" "buckets" {
  for_each = { files = aws_s3_bucket.files.id, web = aws_s3_bucket.web.id, handover = aws_s3_bucket.handover.id }
  bucket   = each.value
  rule {
    object_ownership = "BucketOwnerEnforced"
  }
}

# As `php artisan storage:cors` sets locally (P1-04, P2-05): the platform's origins only (its CloudFront
# address and its domain); POST, GET, PUT; ETag exposed for video parts.
resource "aws_s3_bucket_cors_configuration" "files" {
  bucket = aws_s3_bucket.files.id
  cors_rule {
    allowed_origins = local.web_origins
    allowed_methods = ["POST", "GET", "PUT"]
    allowed_headers = ["*"]
    expose_headers  = ["ETag"]
    max_age_seconds = 3000
  }
}

# Old versions expire after 30 days; unfinished multipart uploads after 2 days. TD-027 (S-02): uploads
# never confirmed or processed (incoming/…, their one prefix since S-02) expire after 1 day.
resource "aws_s3_bucket_lifecycle_configuration" "files" {
  bucket = aws_s3_bucket.files.id
  rule {
    id     = "abandoned-incoming-uploads"
    status = "Enabled"
    filter {
      prefix = "incoming/"
    }
    expiration {
      days = 1
    }
    noncurrent_version_expiration {
      noncurrent_days = 1
    }
  }
  rule {
    id     = "old-versions-and-unfinished-uploads"
    status = "Enabled"
    filter {}
    noncurrent_version_expiration {
      noncurrent_days = 30
    }
    abort_incomplete_multipart_upload {
      days_after_initiation = 2
    }
  }
}

# The export holds real people's data: nothing stays longer than 7 days, whatever happens to the
# runbook's own delete. No versioning: a delete is final.
resource "aws_s3_bucket_lifecycle_configuration" "handover" {
  bucket = aws_s3_bucket.handover.id
  rule {
    id     = "export-and-manifest-expire"
    status = "Enabled"
    filter {}
    expiration {
      days = 7
    }
    abort_incomplete_multipart_upload {
      days_after_initiation = 1
    }
  }
}

data "aws_iam_policy_document" "handover_bucket" {
  statement {
    sid       = "DenyInsecureTransport"
    effect    = "Deny"
    actions   = ["s3:*"]
    resources = [aws_s3_bucket.handover.arn, "${aws_s3_bucket.handover.arn}/*"]
    principals {
      type        = "*"
      identifiers = ["*"]
    }
    condition {
      test     = "Bool"
      variable = "aws:SecureTransport"
      values   = ["false"]
    }
  }
  statement {
    sid       = "DenyUnencryptedUploads"
    effect    = "Deny"
    actions   = ["s3:PutObject"]
    resources = ["${aws_s3_bucket.handover.arn}/*"]
    principals {
      type        = "*"
      identifiers = ["*"]
    }
    condition {
      test     = "StringNotEquals"
      variable = "s3:x-amz-server-side-encryption"
      values   = ["AES256"]
    }
  }
}

resource "aws_s3_bucket_policy" "handover" {
  bucket = aws_s3_bucket.handover.id
  policy = data.aws_iam_policy_document.handover_bucket.json
}

data "aws_iam_policy_document" "web_bucket" {
  statement {
    sid       = "CloudFrontReadsTheWebBuild"
    actions   = ["s3:GetObject"]
    resources = ["${aws_s3_bucket.web.arn}/*"]
    principals {
      type        = "Service"
      identifiers = ["cloudfront.amazonaws.com"]
    }
    condition {
      test     = "StringEquals"
      variable = "AWS:SourceArn"
      values   = [aws_cloudfront_distribution.main.arn]
    }
  }
  statement {
    sid       = "DenyInsecureTransport"
    effect    = "Deny"
    actions   = ["s3:*"]
    resources = [aws_s3_bucket.web.arn, "${aws_s3_bucket.web.arn}/*"]
    principals {
      type        = "*"
      identifiers = ["*"]
    }
    condition {
      test     = "Bool"
      variable = "aws:SecureTransport"
      values   = ["false"]
    }
  }
}

resource "aws_s3_bucket_policy" "web" {
  bucket = aws_s3_bucket.web.id
  policy = data.aws_iam_policy_document.web_bucket.json
}

data "aws_iam_policy_document" "files_bucket" {
  statement {
    sid       = "DenyInsecureTransport"
    effect    = "Deny"
    actions   = ["s3:*"]
    resources = [aws_s3_bucket.files.arn, "${aws_s3_bucket.files.arn}/*"]
    principals {
      type        = "*"
      identifiers = ["*"]
    }
    condition {
      test     = "Bool"
      variable = "aws:SecureTransport"
      values   = ["false"]
    }
  }
}

resource "aws_s3_bucket_policy" "files" {
  bucket = aws_s3_bucket.files.id
  policy = data.aws_iam_policy_document.files_bucket.json
}

# One secret, created empty: a person enters its JSON keys (runbook 2.4): APP_KEY, ANTHROPIC_API_KEY,
# DB_APP_PASSWORD (TD-100) and, with Postmark, POSTMARK_SERVER_TOKEN. Never AUTH_FIXED_CODE: production
# refuses to start with it (FixedCodeTest). Terraform never holds a value. The master database
# password is RDS's own secret, used by the migrate task only.
resource "aws_secretsmanager_secret" "app" {
  name                    = "${local.name}/app"
  description             = "Prodmee production: APP_KEY, ANTHROPIC_API_KEY, DB_APP_PASSWORD, POSTMARK_SERVER_TOKEN (values entered by a person)"
  recovery_window_in_days = 30
}

resource "aws_ecr_repository" "api" {
  name                 = "${local.name}-api"
  image_tag_mutability = "IMMUTABLE"
  image_scanning_configuration {
    scan_on_push = true
  }
  encryption_configuration {
    encryption_type = "AES256"
  }
}

resource "aws_ecr_lifecycle_policy" "api" {
  repository = aws_ecr_repository.api.name
  policy = jsonencode({
    rules = [{
      rulePriority = 1
      description  = "Keep the last 20 images"
      selection    = { tagStatus = "any", countType = "imageCountMoreThan", countNumber = 20 }
      action       = { type = "expire" }
    }]
  })
}

resource "aws_cloudwatch_log_group" "roles" {
  for_each          = toset(["api", "worker", "scheduler", "migrate"])
  name              = "/${local.name}/${each.key}"
  retention_in_days = 90
}
