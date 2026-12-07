---
paths:
  - 'app/Actions/Helpers/Video/**'
---

# Video

## Shop videos: browser to R2 incoming/, finished through the model's Update…Images action
HELP-5131, Raul, 7 Dec 2026. Product, trade unit, master and category videos live on the `video-r2` disk (bucket awreels-videos in a separate Cloudflare account, served at the video domain), never on the main account. The browser PUTs the file to `incoming/<ulid>.<ext>` with a link from CreateVideoUploadUrl (content type signed, 2 GB cap), then sends `video_upload` = that key to the model's own Update…Images action (WithHostedVideoUpload), so authorisation is the same as pasting a link; there is no generic model+column finish endpoint. The action checks the object exists and its size, then ProcessUploadedVideo converts it (ffmpeg via the Process facade, H.264/AAC, faststart, 1080p cap), stores v/<md5>.mp4 + .jpg poster, deletes the incoming file and saves the URL through the same action (dependants follow). The stored value is the plain URL; the poster is derived by swapping .mp4 for .jpg. Players use HostedOrEmbedVideo (native video for files, iframe otherwise). A bucket lifecycle rule ("Delete abandoned uploads") deletes anything in incoming/ after 1 day, so a conversion must start within a day of the upload. Test edge caching with GET: `curl -I` (HEAD) always shows DYNAMIC.
