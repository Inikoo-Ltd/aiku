---
paths:
  - 'resources/js/Components/Video/**'
---

# Components Video

## Staff set a video with VideoPicker everywhere
INI-699, 11 Dec 2026. The website workshop Video and CTA video blocks (VideoSettings) and the catalogue Media tab (ImagesManagement) both use @/Components/Video/VideoPicker.vue: current video with Remove, Upload video, Choose from our videos, then one "or paste a link" field. There is no source dropdown and no embed code field: a pasted embed code becomes its iframe's player link (videoFromPaste in hostedVideo.ts); every embed saved before was a YouTube/Vimeo iframe. The Media tab passes saves-upload-on-model so the upload key goes to the model's own Update…Images action (dialog can close while it converts); the workshop converts through ConvertVideoUpload. HostedOrEmbedVideo frames embeddableVideoUrl(src), because YouTube watch/youtu.be and vimeo.com page links refuse to play in an iframe. Department description videos are set only in the department's Media tab.
