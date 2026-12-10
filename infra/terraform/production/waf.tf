# B5 (Pedram, 2026-12-10): a basic web application firewall on CloudFront, production only (staging
# has none). CloudFront's web ACLs live in us-east-1. Three rules, in order:
# 1. AWS's list of known bad addresses (AWSManagedRulesAmazonIpReputationList): blocked.
# 2. AWS's standard rules (AWSManagedRulesCommonRuleSet), with one rule counted instead of blocked:
#    SizeRestrictions_BODY blocks request bodies over 8 KB, and the API takes larger JSON (notes and
#    long texts up to 10,000 characters, one field up to 100,000). Files never pass through here (they
#    go to S3 by presigned URL). If a real save is ever blocked, the rule's name is in the WAF's
#    sampled requests: count that one rule too (runbook 2.11).
# 3. A rate limit on sign-in (TD-014): more than 100 requests in 5 minutes from one address to
#    /api/v1/auth/ are blocked until the rate falls.
# About $8–10 a month at small traffic (a web ACL, three rules, requests).

resource "aws_wafv2_web_acl" "main" {
  provider    = aws.us_east_1
  name        = "${local.name}-edge"
  description = "Prodmee production: known bad addresses, AWS standard rules, a sign-in rate limit"
  scope       = "CLOUDFRONT"

  default_action {
    allow {}
  }

  rule {
    name     = "aws-ip-reputation"
    priority = 0
    override_action {
      none {}
    }
    statement {
      managed_rule_group_statement {
        vendor_name = "AWS"
        name        = "AWSManagedRulesAmazonIpReputationList"
      }
    }
    visibility_config {
      cloudwatch_metrics_enabled = true
      metric_name                = "${local.name}-ip-reputation"
      sampled_requests_enabled   = true
    }
  }

  rule {
    name     = "aws-common"
    priority = 1
    override_action {
      none {}
    }
    statement {
      managed_rule_group_statement {
        vendor_name = "AWS"
        name        = "AWSManagedRulesCommonRuleSet"
        rule_action_override {
          name = "SizeRestrictions_BODY"
          action_to_use {
            count {}
          }
        }
      }
    }
    visibility_config {
      cloudwatch_metrics_enabled = true
      metric_name                = "${local.name}-common"
      sampled_requests_enabled   = true
    }
  }

  rule {
    name     = "sign-in-rate"
    priority = 2
    action {
      block {}
    }
    statement {
      rate_based_statement {
        limit                 = 100
        evaluation_window_sec = 300
        aggregate_key_type    = "IP"
        scope_down_statement {
          byte_match_statement {
            search_string         = "/api/v1/auth/"
            positional_constraint = "STARTS_WITH"
            field_to_match {
              uri_path {}
            }
            text_transformation {
              priority = 0
              type     = "NONE"
            }
          }
        }
      }
    }
    visibility_config {
      cloudwatch_metrics_enabled = true
      metric_name                = "${local.name}-sign-in-rate"
      sampled_requests_enabled   = true
    }
  }

  visibility_config {
    cloudwatch_metrics_enabled = true
    metric_name                = "${local.name}-edge"
    sampled_requests_enabled   = true
  }
}

output "waf_web_acl" {
  description = "The CloudFront web ACL (us-east-1)."
  value       = aws_wafv2_web_acl.main.arn
}
