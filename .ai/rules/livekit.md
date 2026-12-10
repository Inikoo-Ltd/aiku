---
paths:
  - 'devops/livekit/**'
---

# Livekit

## The calls certificate needs a classic (RFC 6962) transparency log stamp
9 Dec 2026 (INI-704). Edge WebView2 built before Dec 2025 still enforces Chrome's old rule of at least one SCT from an RFC 6962 log (Chrome dropped it on 15 Apr 2026), so Verba Desktop calls fail with ERR_CERTIFICATE_TRANSPARENCY_REQUIRED on PCs whose Edge no longer updates when calls.aiku.io carries only tiled-log SCTs. No CA promises a classic stamp (Let's Encrypt gave one on 8 of 9 other certificates sampled that day), so changing CA (Google Trust Services, ZeroSSL) is only the fallback if the retries keep failing. haproxy-cert-deploy checks each renewed certificate (`Extensions: none` in `openssl x509 -ext ct_precert_scts` = classic log) and asks for another, 3 times a week at most; it always installs the new certificate first, never hold one back. The classic logs on Chrome's list that day stop taking certificates that expire after 2027, so the lasting fix is an up-to-date WebView2 on the PC.
