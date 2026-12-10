# Every value of the colleague's account is supplied by him (B2): nothing here is guessed. A
# variable with no default must be set in production.tfvars (runbook 2.1).

variable "account_id" {
  description = "His AWS account id (12 digits). The provider refuses any other account."
  type        = string
  validation {
    condition     = can(regex("^[0-9]{12}$", var.account_id))
    error_message = "account_id is 12 digits."
  }
}

variable "region" {
  description = "The region of the platform (expected eu-west-1)."
  type        = string
  default     = "eu-west-1"
}

variable "domain" {
  description = "The platform's address, the old platform's domain it takes over at cutover (Q15), for example app.example.com."
  type        = string
}

variable "certificate_arn" {
  description = "An ACM certificate in us-east-1 covering var.domain, DNS-validated (CloudFront needs it in us-east-1)."
  type        = string
  validation {
    condition     = can(regex("^arn:aws:acm:us-east-1:[0-9]{12}:certificate/", var.certificate_arn))
    error_message = "certificate_arn is an ACM certificate ARN in us-east-1."
  }
}

variable "domain_live" {
  description = "false until cutover C6: the platform answers on its CloudFront address only. true at C6: CloudFront also answers on var.domain and the app's links use it."
  type        = bool
  default     = false
}

variable "platform_live" {
  description = "Set true at go-live (C6). From then on a clean start (db_clean_start_snapshot) and turning deletion protection off are refused by the plan."
  type        = bool
  default     = false
}

variable "old_bucket_name" {
  description = "The old platform's S3 bucket (same account). Read only, for legacy:files-copy."
  type        = string
}

variable "old_bucket_kms_key_arn" {
  description = "The KMS key of the old bucket's objects, if they are encrypted with one (SSE-KMS); null for SSE-S3 or none."
  type        = string
  default     = null
}

variable "old_bucket_access" {
  description = "true while the copy may run: a separate read-only policy (get and list) on the old bucket. Set false after the rollback window (runbook 6) and apply: the policy is removed."
  type        = bool
  default     = true
}

variable "alarm_email" {
  description = "The address the alarms go to (TD-086). AWS sends a confirmation mail; until it is confirmed, alarms reach nobody."
  type        = string
}

variable "mail_provider" {
  description = "postmark (first choice) or ses. Postmark is reached over SMTP with the server token as user and password (no new code); SES with the task role."
  type        = string
  default     = "postmark"
  validation {
    condition     = contains(["postmark", "ses"], var.mail_provider)
    error_message = "mail_provider is postmark or ses."
  }
}

variable "mail_from_address" {
  description = "The sender of sign-in codes, an address of a domain verified with the mail provider (for example no-reply@example.com)."
  type        = string
}

variable "mail_from_name" {
  description = "The sender's name."
  type        = string
  default     = "Prodmee"
}

variable "image_tag" {
  description = "The API image tag (a commit SHA) in the task definitions Terraform registers. Deploys register their own revisions; the services ignore later changes."
  type        = string
  default     = "not-deployed"
}

variable "db_instance_class" {
  description = "The database size (Q14: small like staging). The first thing to raise if the database is the bottleneck."
  type        = string
  default     = "db.t4g.micro"
}

variable "db_deletion_protection" {
  description = "Keep true. false only for a clean start before go-live (runbook 'Clean start'); refused once platform_live."
  type        = bool
  default     = true
}

variable "db_clean_start_snapshot" {
  description = "Before go-live only: the empty snapshot (C3) to rebuild the database from (runbook 'Clean start'). null otherwise. Refused once platform_live."
  type        = string
  default     = null
}

variable "db_generation" {
  description = "Raised by one at each clean start, so each replaced database leaves a final snapshot of its own name."
  type        = number
  default     = 1
}
