package io.aiku.droid.ui.verba

import android.annotation.SuppressLint
import android.graphics.Bitmap
import android.graphics.Matrix
import android.media.ExifInterface
import java.io.InputStream

data class VerbaPhotoTurn(val degrees: Float, val isMirrored: Boolean) {
    companion object {
        val UPRIGHT = VerbaPhotoTurn(0f, isMirrored = false)

        fun of(orientation: Int): VerbaPhotoTurn = when (orientation) {
            ExifInterface.ORIENTATION_FLIP_HORIZONTAL -> VerbaPhotoTurn(0f, isMirrored = true)
            ExifInterface.ORIENTATION_ROTATE_180 -> VerbaPhotoTurn(180f, isMirrored = false)
            ExifInterface.ORIENTATION_FLIP_VERTICAL -> VerbaPhotoTurn(180f, isMirrored = true)
            ExifInterface.ORIENTATION_TRANSPOSE -> VerbaPhotoTurn(90f, isMirrored = true)
            ExifInterface.ORIENTATION_ROTATE_90 -> VerbaPhotoTurn(90f, isMirrored = false)
            ExifInterface.ORIENTATION_TRANSVERSE -> VerbaPhotoTurn(270f, isMirrored = true)
            ExifInterface.ORIENTATION_ROTATE_270 -> VerbaPhotoTurn(270f, isMirrored = false)
            else -> UPRIGHT
        }

        @SuppressLint("ExifInterface")
        fun storedIn(photo: InputStream): VerbaPhotoTurn = runCatching {
            of(ExifInterface(photo).getAttributeInt(ExifInterface.TAG_ORIENTATION, ExifInterface.ORIENTATION_NORMAL))
        }.getOrDefault(UPRIGHT)
    }
}

fun Bitmap.turned(turn: VerbaPhotoTurn, scale: Float = 1f): Bitmap {
    if (turn == VerbaPhotoTurn.UPRIGHT && scale == 1f) {
        return this
    }
    val matrix = Matrix().apply {
        postScale(scale, scale)
        postRotate(turn.degrees)
        if (turn.isMirrored) {
            postScale(-1f, 1f)
        }
    }
    return Bitmap.createBitmap(this, 0, 0, width, height, matrix, true)
}
