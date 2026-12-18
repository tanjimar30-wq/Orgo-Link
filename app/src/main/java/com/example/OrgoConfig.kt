package com.example

import android.net.Uri

object OrgoConfig {
  const val BASE_URL = "https://link.orgo.com.bd/"
  const val USER_AGENT_SUFFIX = " OrgoLinkAndroid/1.0"

  val ALLOWED_HOSTS = setOf("link.orgo.com.bd", "www.link.orgo.com.bd")

  fun isInternalHost(host: String?): Boolean {
    if (host.isNullOrBlank()) return false
    return host.lowercase() in ALLOWED_HOSTS
  }

  fun isInternalUri(uri: Uri?): Boolean {
    if (uri == null) return false
    val scheme = uri.scheme?.lowercase()
    return (scheme == "https" || scheme == "http") && isInternalHost(uri.host)
  }

  fun resolveInitialUrl(intentUri: Uri?): String {
    if (intentUri != null && isInternalUri(intentUri)) {
      return intentUri.toString()
    }
    return BASE_URL
  }
}
