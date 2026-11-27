# Renamed to backend.tf after the first apply, then `terraform init -migrate-state` (runbook).
terraform {
  backend "s3" {
    bucket       = "prodmee-staging-tfstate-049681810267"
    key          = "bootstrap/terraform.tfstate"
    region       = "eu-west-1"
    profile      = "prodmee-staging"
    encrypt      = true
    use_lockfile = true
  }
}
