package com.example.web

import android.Manifest
import android.annotation.SuppressLint
import android.app.DownloadManager
import android.content.ActivityNotFoundException
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.graphics.Bitmap
import android.net.Uri
import android.os.Environment
import android.os.Message
import android.webkit.CookieManager
import android.webkit.DownloadListener
import android.webkit.JsResult
import android.webkit.PermissionRequest
import android.webkit.URLUtil
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebResourceError
import android.webkit.WebResourceRequest
import android.webkit.WebSettings
import android.webkit.WebView
import android.webkit.WebViewClient
import android.widget.Toast
import androidx.core.content.ContextCompat
import com.example.OrgoConfig
import com.example.OrgoViewModel
import com.example.R

class OrgoWebBridge(
  private val context: Context,
  private val viewModel: OrgoViewModel,
  private val onLaunchFileChooser: (
    filePathCallback: ValueCallback<Array<Uri>>,
    fileChooserParams: WebChromeClient.FileChooserParams?,
  ) -> Unit,
  private val onRequestAndroidPermissions: (permissions: Array<String>) -> Unit,
  private val shouldShowRationale: (permission: String) -> Boolean,
) {

  @SuppressLint("SetJavaScriptEnabled")
  fun createWebView(initialUrl: String): WebView {
    val webView = WebView(context)

    val cookieManager = CookieManager.getInstance()
    cookieManager.setAcceptCookie(true)
    cookieManager.setAcceptThirdPartyCookies(webView, true)

    webView.settings.apply {
      javaScriptEnabled = true
      domStorageEnabled = true
      databaseEnabled = true
      allowContentAccess = true
      allowFileAccess = false
      mediaPlaybackRequiresUserGesture = false
      javaScriptCanOpenWindowsAutomatically = true
      setSupportMultipleWindows(true)
      useWideViewPort = true
      loadWithOverviewMode = true
      builtInZoomControls = false
      displayZoomControls = false
      mixedContentMode = WebSettings.MIXED_CONTENT_NEVER_ALLOW
      cacheMode = WebSettings.LOAD_DEFAULT
      userAgentString = (userAgentString ?: "") + OrgoConfig.USER_AGENT_SUFFIX
    }

    webView.overScrollMode = WebView.OVER_SCROLL_NEVER

    webView.webViewClient =
      object : WebViewClient() {
        override fun shouldOverrideUrlLoading(
          view: WebView?,
          request: WebResourceRequest?,
        ): Boolean {
          val uri = request?.url ?: return false
          return handleUriRouting(uri)
        }

        override fun onPageStarted(view: WebView?, url: String?, favicon: Bitmap?) {
          if (!url.isNullOrBlank()) {
            viewModel.onPageStarted(url)
          }
        }

        override fun onPageFinished(view: WebView?, url: String?) {
          CookieManager.getInstance().flush()
          viewModel.onPageFinished(
            url = url ?: OrgoConfig.BASE_URL,
            canGoBack = view?.canGoBack() == true,
          )
        }

        override fun doUpdateVisitedHistory(view: WebView?, url: String?, isReload: Boolean) {
          viewModel.onNavigationStateChanged(view?.canGoBack() == true)
        }

        override fun onReceivedError(
          view: WebView?,
          request: WebResourceRequest?,
          error: WebResourceError?,
        ) {
          if (request?.isForMainFrame == true) {
            viewModel.onMainFrameError(
              errorCode = error?.errorCode ?: -1,
              description = error?.description?.toString().orEmpty(),
              failingUrl = request.url?.toString() ?: OrgoConfig.BASE_URL,
            )
          }
        }
      }

    webView.webChromeClient =
      object : WebChromeClient() {
        override fun onProgressChanged(view: WebView?, newProgress: Int) {
          viewModel.onProgressChanged(newProgress)
        }

        override fun onShowFileChooser(
          webView: WebView?,
          filePathCallback: ValueCallback<Array<Uri>>,
          fileChooserParams: FileChooserParams?,
        ): Boolean {
          onLaunchFileChooser(filePathCallback, fileChooserParams)
          return true
        }

        override fun onPermissionRequest(request: PermissionRequest?) {
          if (request == null) return
          val originHost = request.origin?.host?.lowercase()
          if (originHost != null && !OrgoConfig.isInternalHost(originHost)) {
            request.deny()
            return
          }

          val neededAndroidPermissions = mutableListOf<String>()
          val supportedResources = mutableListOf<String>()

          for (res in request.resources) {
            when (res) {
              PermissionRequest.RESOURCE_AUDIO_CAPTURE -> {
                supportedResources.add(res)
                if (
                  ContextCompat.checkSelfPermission(context, Manifest.permission.RECORD_AUDIO) !=
                    PackageManager.PERMISSION_GRANTED
                ) {
                  neededAndroidPermissions.add(Manifest.permission.RECORD_AUDIO)
                }
              }
              PermissionRequest.RESOURCE_VIDEO_CAPTURE -> {
                supportedResources.add(res)
                if (
                  ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) !=
                    PackageManager.PERMISSION_GRANTED
                ) {
                  neededAndroidPermissions.add(Manifest.permission.CAMERA)
                }
              }
            }
          }

          if (supportedResources.isEmpty()) {
            request.deny()
            return
          }

          if (neededAndroidPermissions.isEmpty()) {
            request.grant(supportedResources.toTypedArray())
          } else {
            val showRationale = neededAndroidPermissions.any { shouldShowRationale(it) }
            viewModel.setPendingWebRtcPermission(
              request = request,
              missingPermissions = neededAndroidPermissions,
              showRationale = showRationale,
            )
            if (!showRationale) {
              onRequestAndroidPermissions(neededAndroidPermissions.toTypedArray())
            }
          }
        }

        override fun onPermissionRequestCanceled(request: PermissionRequest?) {
          super.onPermissionRequestCanceled(request)
        }

        override fun onJsAlert(
          view: WebView?,
          url: String?,
          message: String?,
          result: JsResult?,
        ): Boolean {
          if (result == null) return false
          viewModel.showJsDialog(message = message.orEmpty(), isConfirm = false, result = result)
          return true
        }

        override fun onJsConfirm(
          view: WebView?,
          url: String?,
          message: String?,
          result: JsResult?,
        ): Boolean {
          if (result == null) return false
          viewModel.showJsDialog(message = message.orEmpty(), isConfirm = true, result = result)
          return true
        }

        override fun onCreateWindow(
          view: WebView?,
          isDialog: Boolean,
          isUserGesture: Boolean,
          resultMsg: Message?,
        ): Boolean {
          val transport = resultMsg?.obj as? WebView.WebViewTransport ?: return false
          val tempWebView = WebView(context)
          tempWebView.webViewClient =
            object : WebViewClient() {
              override fun shouldOverrideUrlLoading(
                subView: WebView?,
                request: WebResourceRequest?,
              ): Boolean {
                val targetUri = request?.url ?: return true
                routeNewWindowUri(view, targetUri)
                subView?.destroy()
                return true
              }

              override fun onPageStarted(subView: WebView?, url: String?, favicon: Bitmap?) {
                if (!url.isNullOrBlank()) {
                  routeNewWindowUri(view, Uri.parse(url))
                }
                subView?.stopLoading()
                subView?.destroy()
              }
            }
          transport.webView = tempWebView
          resultMsg.sendToTarget()
          return true
        }
      }

    webView.setDownloadListener(
      DownloadListener { url, userAgent, contentDisposition, mimetype, _ ->
        enqueueDownload(url, userAgent, contentDisposition, mimetype)
      }
    )

    webView.loadUrl(initialUrl)
    return webView
  }

  private fun routeNewWindowUri(mainWebView: WebView?, uri: Uri) {
    if (OrgoConfig.isInternalUri(uri)) {
      mainWebView?.loadUrl(uri.toString())
    } else {
      openExternalUri(uri)
    }
  }

  private fun handleUriRouting(uri: Uri): Boolean {
    val scheme = uri.scheme?.lowercase().orEmpty()
    if (scheme != "http" && scheme != "https") {
      openExternalUri(uri)
      return true
    }
    if (OrgoConfig.isInternalHost(uri.host)) {
      return false
    }
    openExternalUri(uri)
    return true
  }

  private fun openExternalUri(uri: Uri) {
    val intent =
      Intent(Intent.ACTION_VIEW, uri).apply {
        addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
      }
    try {
      context.startActivity(intent)
    } catch (_: ActivityNotFoundException) {
      Toast.makeText(context, uri.toString(), Toast.LENGTH_SHORT).show()
    }
  }

  private fun enqueueDownload(
    url: String?,
    userAgent: String?,
    contentDisposition: String?,
    mimetype: String?,
  ) {
    if (url.isNullOrBlank()) return
    val uri = Uri.parse(url)
    if (uri.scheme?.lowercase() !in setOf("http", "https")) {
      openExternalUri(uri)
      return
    }
    try {
      val fileName = URLUtil.guessFileName(url, contentDisposition, mimetype)
      val request =
        DownloadManager.Request(uri).apply {
          setMimeType(mimetype)
          val cookie = CookieManager.getInstance().getCookie(url)
          if (!cookie.isNullOrBlank()) addRequestHeader("Cookie", cookie)
          if (!userAgent.isNullOrBlank()) addRequestHeader("User-Agent", userAgent)
          setTitle(fileName)
          setNotificationVisibility(DownloadManager.Request.VISIBILITY_VISIBLE_NOTIFY_COMPLETED)
          setDestinationInExternalPublicDir(Environment.DIRECTORY_DOWNLOADS, fileName)
        }
      val dm = context.getSystemService(Context.DOWNLOAD_SERVICE) as DownloadManager
      dm.enqueue(request)
      Toast.makeText(context, context.getString(R.string.download_started), Toast.LENGTH_SHORT)
        .show()
    } catch (_: Exception) {
      openExternalUri(uri)
    }
  }
}
