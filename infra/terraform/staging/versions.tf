# Staging (Staging phase S-01; docs/reviews/STAGING-plan.md). Every apply from a saved plan Pedram
# approved (R3). Profile prodmee-staging, account 049681810267 only; the default VPC is never used.

terraform {
  required_version = "~> 1.17.2"

  required_providers {
    aws = {
      source  = "hashicorp/aws"
      version = "= 6.73.0"
    }
  }

  backend "s3" {
    bucket       = "prodmee-staging-tfstate-049681810267"
    key          = "staging/terraform.tfstate"
    region       = "eu-west-1"
    profile      = "prodmee-staging"
    encrypt      = true
    use_lockfile = true
  }
}

provider "aws" {
  region              = "eu-west-1"
  profile             = "prodmee-staging"
  allowed_account_ids = ["049681810267"]

  default_tags {
    tags = local.tags
  }
}

locals {
  name       = "prodmee-staging"
  account_id = "049681810267"
  region     = "eu-west-1"
  tags = {
    Project     = "prodmee"
    Environment = "staging"
    ManagedBy   = "terraform"
  }
  azs = ["eu-west-1a", "eu-west-1b"]
}
