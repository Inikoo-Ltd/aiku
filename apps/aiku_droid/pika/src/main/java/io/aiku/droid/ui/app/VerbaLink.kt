package io.aiku.droid.ui.app

import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.net.Uri

const val VERBA_PACKAGE = "io.aiku.verba"
const val VERBA_OPEN_CONVERSATION_ACTION = "io.aiku.verba.action.OPEN_CONVERSATION"
const val VERBA_LINK_VERSION = 1
const val VERBA_EXTRA_VERSION = "io.aiku.verba.extra.VERSION"
const val VERBA_EXTRA_CONVERSATION = "io.aiku.verba.extra.CONVERSATION"

fun Context.openVerbaConversation(conversationUlid: String) {
    val intent = Intent(VERBA_OPEN_CONVERSATION_ACTION)
        .setPackage(VERBA_PACKAGE)
        .putExtra(VERBA_EXTRA_VERSION, VERBA_LINK_VERSION)
        .putExtra(VERBA_EXTRA_CONVERSATION, conversationUlid)
        .addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
    try {
        startActivity(intent)
    } catch (_: ActivityNotFoundException) {
        openVerbaListing()
    }
}

private fun Context.openVerbaListing() {
    val market = Intent(Intent.ACTION_VIEW, Uri.parse("market://details?id=$VERBA_PACKAGE")).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
    try {
        startActivity(market)
    } catch (_: ActivityNotFoundException) {
        startActivity(Intent(Intent.ACTION_VIEW, Uri.parse("https://play.google.com/store/apps/details?id=$VERBA_PACKAGE")).addFlags(Intent.FLAG_ACTIVITY_NEW_TASK))
    }
}
