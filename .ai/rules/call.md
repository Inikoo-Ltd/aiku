---
paths:
  - 'resources/js/Components/Messaging/Call/**'
---

# Call

## Call backgrounds: processor before publish, MediaPipe self-hosted, picture stays in the browser
HELP-5088, 3 Dec 2026. Camera background (blur, preset gradient, uploaded picture) is @livekit/track-processors applied by staffCallBackground.applyCallBackground to the camera track BEFORE it is published (startCamera and the join path both go through withBackground); if it fails the track is stopped and the camera stays off, so others never see the room the person chose to hide. Never switch to setCameraEnabled(true) for the camera. MediaPipe wasm is served by our own build (mediapipeVisionWasm in vite.app-plugins.mjs, assets/mediapipe-vision-<version>/, virtual:mediapipe-vision) and the selfie_segmenter.tflite model is committed beside the module: never fall back to the library's jsdelivr/googleapis defaults. The choice is localStorage (aiku.staff-call.background) and the uploaded picture IndexedDB (aiku-staff-call/background), shrunk to 1920x1080 JPEG; neither reaches the server, so there is nothing to erase. Joining with the camera on (store start video, accept with camera, joinMeeting) first awaits useStaffCalls().checkCamera(), which opens StaffCallCameraCheck (mounted in StaffCallHost and on StaffMeeting for colleagues): a live preview with the background picker, then join with camera, without, or cancel. It resolves true straight away when no check view is mounted or data use is Audio only, so a new entry point never hangs; moving a call to its own tab (StaffCallWindow) passes checkCamera=false.
