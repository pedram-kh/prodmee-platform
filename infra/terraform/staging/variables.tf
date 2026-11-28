variable "image_tag" {
  description = "The API image tag (a commit SHA) in the task definitions Terraform registers. Deploys register their own revisions; the services ignore later changes."
  type        = string
  default     = "not-deployed"
}

variable "github_repository" {
  description = "owner/name of the repository whose main branch and staging environment may assume the deploy role."
  type        = string
  default     = "pedram-kh/prodmee-platform"
}

# The repository's OIDC subject prefix. It uses GitHub's immutable subject (owner and repository with
# their numeric ids; `gh api repos/<repo>/actions/oidc/customization/sub` → sub_claim_prefix), so a
# renamed or re-created repository of the same name can never assume these roles.
variable "github_subject_prefix" {
  description = "The OIDC token's subject prefix for this repository (GitHub's immutable subject)."
  type        = string
  default     = "repo:pedram-kh@104519025/prodmee-platform@1454542509"
}
