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
