# Mail for sign-in codes (B3; Pedram's addition of 2026-12-10): Postmark first, SES the alternative,
# chosen by `mail_provider`. The colleague controls the domain's DNS: nothing here writes a DNS record;
# the records to add are outputs (SES) or shown in Postmark's own console (Postmark).
#
# - postmark: nothing in AWS. A person creates the Postmark server, verifies the sender domain there
#   (DKIM and Return-Path records), and enters the server token in the app secret
#   (POSTMARK_SERVER_TOKEN). The app sends over SMTP (smtp.postmarkapp.com:587, STARTTLS).
# - ses: the domain identity below with Easy DKIM; the three DKIM CNAME records are an output. SES
#   starts in its sandbox (only verified recipients): production access is requested in the SES
#   console (runbook 1.3; AWS answers within about a day, sometimes longer).

resource "aws_sesv2_email_identity" "domain" {
  count          = var.mail_provider == "ses" ? 1 : 0
  email_identity = split("@", var.mail_from_address)[1]
}
