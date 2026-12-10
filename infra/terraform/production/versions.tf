# NOT IN USE (ruling C1, PROD-COMPOSE-01, 2026-12-10): production runs with Docker Compose on one server
# (deploy/compose, docs/runbooks/deploy-compose.md). This configuration is kept as the alternative path.
#
# Production (LEGACY-02 run 2, Part B). Written and validated in this repository; built and operated
# by Pedram's colleague in HIS AWS account (R7). Nothing here names a value of that account: every
# account-specific value is a variable he supplies in his own `production.tfvars` and `backend.hcl`,
# never committed (see the runbook docs/runbooks/deploy-cutover.md, section 2).
#
# Staging's design (infra/terraform/staging) is reused by copy, not through shared modules: moving
# staging's resources into modules would change every staging address, and this run makes no AWS
# call to prove that plan unchanged. Staging's files are not touched.

terraform {
  required_version = "~> 1.17.2"

  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "= 6.73.0"
    }
  }

  # Partial configuration: `terraform init -backend-config=backend.hcl` with his state bucket,
  # key, region (runbook 2.2). Locking with the state bucket's own lock file.
  backend "s3" {}
}

provider "aws" {
  region              = var.region
  allowed_account_ids = [var.account_id]

  default_tags {
    tags = local.tags
  }
}

# Route 53 health checks publish their metric in us-east-1 only: the health alarm (TD-101) and its
# topic live there.
provider "aws" {
  alias               = "us_east_1"
  region              = "us-east-1"
  allowed_account_ids = [var.account_id]

  default_tags {
    tags = local.tags
  }
}

locals {
  name = "prodmee-production"
  tags = {
    Project     = "prodmee"
    Environment = "production"
    ManagedBy   = "terraform"
  }
  azs = ["${var.region}a", "${var.region}b"]
}
