package com.example.ui

import android.Manifest
import android.app.Activity
import android.content.Context
import android.content.Intent
import android.content.pm.PackageManager
import android.net.Uri
import android.provider.MediaStore
import android.view.ViewGroup
import android.webkit.ValueCallback
import android.webkit.WebChromeClient
import android.webkit.WebView
import android.widget.Toast
import androidx.activity.compose.BackHandler
import androidx.activity.compose.rememberLauncherForActivityResult
import androidx.activity.result.contract.ActivityResultContracts
import androidx.compose.animation.AnimatedVisibility
import androidx.compose.animation.fadeIn
import androidx.compose.animation.fadeOut
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.WindowInsets
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.imePadding
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.safeDrawing
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.layout.widthIn
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.outlined.CloudOff
import androidx.compose.material.icons.outlined.OpenInBrowser
import androidx.compose.material.icons.rounded.Refresh
import androidx.compose.material.icons.rounded.Videocam
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.DisposableEffect
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableLongStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Brush
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.layout.ContentScale
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.platform.testTag
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.res.stringResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.viewinterop.AndroidView
import androidx.core.app.ActivityCompat
import androidx.core.content.ContextCompat
import androidx.core.content.FileProvider
import androidx.lifecycle.Lifecycle
import androidx.lifecycle.LifecycleEventObserver
import androidx.lifecycle.compose.LocalLifecycleOwner
import androidx.lifecycle.compose.collectAsStateWithLifecycle
import com.example.OrgoViewModel
import com.example.R
import com.example.WebErrorState
import com.example.ui.theme.OrgoBlue
import com.example.ui.theme.OrgoTeal
import com.example.web.OrgoWebBridge
import java.io.File

@Composable
fun OrgoAppScreen(
  viewModel: OrgoViewModel,
  initialUrl: String,
  incomingDeepLinkUrl: String?,
  onDeepLinkConsumed: () -> Unit,
  onExitApp: () -> Unit,
) {
  val uiState by viewModel.uiState.collectAsStateWithLifecycle()
  val context = LocalContext.current
  val activity = context as? Activity
  val lifecycleOwner = LocalLifecycleOwner.current

  var pendingFileCallback by remember { mutableStateOf<ValueCallback<Array<Uri>>?>(null) }
  var pendingCameraFile by remember { mutableStateOf<File?>(null) }
  var pendingCameraUri by remember { mutableStateOf<Uri?>(null) }
  var lastBackPressMs by remember { mutableLongStateOf(0L) }

  val fileChooserLauncher =
    rememberLauncherForActivityResult(ActivityResultContracts.StartActivityForResult()) { result ->
      val callback = pendingFileCallback
      pendingFileCallback = null
      if (callback == null) return@rememberLauncherForActivityResult

      val uris = parseChooserResult(result.resultCode, result.data, pendingCameraFile, pendingCameraUri)
      pendingCameraFile = null
      pendingCameraUri = null
      callback.onReceiveValue(uris)
    }

  val permissionsLauncher =
    rememberLauncherForActivityResult(ActivityResultContracts.RequestMultiplePermissions()) {
      results ->
      viewModel.onAndroidPermissionsResult(results) { perm ->
        ContextCompat.checkSelfPermission(context, perm) == PackageManager.PERMISSION_GRANTED
      }
    }

  val webView =
    remember(initialUrl) {
      val bridge =
        OrgoWebBridge(
          context = context,
          viewModel = viewModel,
          onLaunchFileChooser = { callback, params ->
            pendingFileCallback?.onReceiveValue(null)
            pendingFileCallback = callback

            val mimeTypes = extractMimeTypes(params)
            val allowMultiple =
              params?.mode == WebChromeClient.FileChooserParams.MODE_OPEN_MULTIPLE

            val contentIntent =
              Intent(Intent.ACTION_GET_CONTENT).apply {
                addCategory(Intent.CATEGORY_OPENABLE)
                type = if (mimeTypes.size == 1) mimeTypes.first() else "*/*"
                if (mimeTypes.isNotEmpty()) {
                  putExtra(Intent.EXTRA_MIME_TYPES, mimeTypes.toTypedArray())
                }
                if (allowMultiple) {
                  putExtra(Intent.EXTRA_ALLOW_MULTIPLE, true)
                }
              }

            val cameraIntents = mutableListOf<Intent>()
            val hasCameraPermission =
              ContextCompat.checkSelfPermission(context, Manifest.permission.CAMERA) ==
                PackageManager.PERMISSION_GRANTED
            val acceptsImages =
              mimeTypes.isEmpty() || mimeTypes.any { it.startsWith("image/") || it == "*/*" }

            if (hasCameraPermission && acceptsImages) {
              runCatching {
                val cameraDir = File(context.cacheDir, "camera").apply { mkdirs() }
                val photoFile = File.createTempFile("orgo_", ".jpg", cameraDir)
                val photoUri =
                  FileProvider.getUriForFile(
                    context,
                    "${context.packageName}.fileprovider",
                    photoFile,
                  )
                pendingCameraFile = photoFile
                pendingCameraUri = photoUri
                Intent(MediaStore.ACTION_IMAGE_CAPTURE).apply {
                  putExtra(MediaStore.EXTRA_OUTPUT, photoUri)
                  addFlags(Intent.FLAG_GRANT_WRITE_URI_PERMISSION)
                }
              }.getOrNull()?.let { cameraIntents.add(it) }
            }

            val chooserIntent =
              Intent(Intent.ACTION_CHOOSER).apply {
                putExtra(Intent.EXTRA_INTENT, contentIntent)
                if (cameraIntents.isNotEmpty()) {
                  putExtra(Intent.EXTRA_INITIAL_INTENTS, cameraIntents.toTypedArray())
                }
              }

            try {
              fileChooserLauncher.launch(chooserIntent)
            } catch (_: Exception) {
              pendingFileCallback?.onReceiveValue(null)
              pendingFileCallback = null
              pendingCameraFile = null
              pendingCameraUri = null
            }
          },
          onRequestAndroidPermissions = { perms -> permissionsLauncher.launch(perms) },
          shouldShowRationale = { perm ->
            activity != null && ActivityCompat.shouldShowRequestPermissionRationale(activity, perm)
          },
        )
      bridge.createWebView(initialUrl).apply {
        layoutParams =
          ViewGroup.LayoutParams(
            ViewGroup.LayoutParams.MATCH_PARENT,
            ViewGroup.LayoutParams.MATCH_PARENT,
          )
      }
    }

  LaunchedEffect(incomingDeepLinkUrl) {
    if (!incomingDeepLinkUrl.isNullOrBlank()) {
      viewModel.clearError()
      webView.loadUrl(incomingDeepLinkUrl)
      onDeepLinkConsumed()
    }
  }

  DisposableEffect(lifecycleOwner, webView) {
    val observer = LifecycleEventObserver { _, event ->
      when (event) {
        Lifecycle.Event.ON_RESUME -> webView.onResume()
        Lifecycle.Event.ON_PAUSE -> webView.onPause()
        else -> Unit
      }
    }
    lifecycleOwner.lifecycle.addObserver(observer)
    onDispose {
      lifecycleOwner.lifecycle.removeObserver(observer)
      pendingFileCallback?.onReceiveValue(null)
      pendingFileCallback = null
      webView.destroy()
    }
  }

  BackHandler {
    webView.evaluateJavascript(
      """
      (function(){
        var call = document.querySelector('.callPanel');
        if (call) {
          var endBtn = call.querySelector('.endCallBtn');
          if (endBtn) { endBtn.click(); return 'closed'; }
        }
        var dlg = document.querySelector('dialog[open]');
        if (dlg) { dlg.close(); return 'closed'; }
        return 'none';
      })();
      """.trimIndent(),
    ) { result ->
      if (result?.contains("closed") == true) {
        return@evaluateJavascript
      }
      if (webView.canGoBack()) {
        webView.goBack()
      } else {
        val now = System.currentTimeMillis()
        if (now - lastBackPressMs < 2000L) {
          onExitApp()
        } else {
          lastBackPressMs = now
          Toast.makeText(context, context.getString(R.string.back_exit_hint), Toast.LENGTH_SHORT)
            .show()
        }
      }
    }
  }

  Scaffold(
    modifier = Modifier.fillMaxSize(),
    containerColor = MaterialTheme.colorScheme.background,
    contentWindowInsets = WindowInsets.safeDrawing,
  ) { innerPadding ->
    Box(
      modifier =
        Modifier
          .fillMaxSize()
          .padding(innerPadding)
          .imePadding(),
    ) {
      AndroidView(
        factory = { webView },
        modifier = Modifier.fillMaxSize().testTag("orgo_webview"),
      )

      if (uiState.loadProgress in 1..99 && uiState.errorState == null) {
        LinearProgressIndicator(
          progress = { uiState.loadProgress / 100f },
          modifier = Modifier.fillMaxWidth().height(3.dp).align(Alignment.TopCenter),
          color = OrgoTeal,
          trackColor = OrgoBlue.copy(alpha = 0.15f),
        )
      }

      uiState.errorState?.let { error ->
        OfflineErrorOverlay(
          error = error,
          onRetry = {
            viewModel.clearError()
            webView.loadUrl(error.failingUrl)
          },
          onOpenBrowser = { openInBrowser(context, error.failingUrl) },
        )
      }

      AnimatedVisibility(
        visible = uiState.isInitialLoading && uiState.errorState == null,
        enter = fadeIn(),
        exit = fadeOut(),
      ) {
        SplashOverlay()
      }
    }
  }

  uiState.jsDialog?.let { dlg ->
    AlertDialog(
      onDismissRequest = { viewModel.resolveJsDialog(confirm = false) },
      title = { Text(text = stringResource(R.string.app_name), fontWeight = FontWeight.Bold) },
      text = { Text(text = dlg.message) },
      confirmButton = {
        Button(
          onClick = { viewModel.resolveJsDialog(confirm = true) },
          modifier = Modifier.testTag("js_dialog_confirm"),
        ) {
          Text("হ্যাঁ / ঠিক আছে")
        }
      },
      dismissButton =
        if (dlg.isConfirm) {
          {
            TextButton(
              onClick = { viewModel.resolveJsDialog(confirm = false) },
              modifier = Modifier.testTag("js_dialog_cancel"),
            ) {
              Text(stringResource(R.string.cancel))
            }
          }
        } else null,
    )
  }

  if (uiState.showCallPermissionRationale) {
    AlertDialog(
      onDismissRequest = { viewModel.dismissCallPermissionRationale(grantProceed = false) },
      icon = {
        Icon(
          imageVector = Icons.Rounded.Videocam,
          contentDescription = null,
          tint = OrgoBlue,
        )
      },
      title = { Text(text = "ক্যামেরা ও মাইক্রোফোন অনুমতি", fontWeight = FontWeight.Bold) },
      text = { Text(text = stringResource(R.string.permission_call_rationale)) },
      confirmButton = {
        Button(
          onClick = {
            val perms = uiState.missingCallPermissions.toTypedArray()
            viewModel.dismissCallPermissionRationale(grantProceed = true)
            if (perms.isNotEmpty()) {
              permissionsLauncher.launch(perms)
            }
          },
          modifier = Modifier.testTag("grant_call_permission_button"),
        ) {
          Text(stringResource(R.string.grant_permission))
        }
      },
      dismissButton = {
        TextButton(
          onClick = { viewModel.dismissCallPermissionRationale(grantProceed = false) },
          modifier = Modifier.testTag("deny_call_permission_button"),
        ) {
          Text(stringResource(R.string.cancel))
        }
      },
    )
  }
}

@Composable
private fun SplashOverlay() {
  Box(
    modifier =
      Modifier
        .fillMaxSize()
        .background(
          Brush.verticalGradient(
            colors = listOf(Color(0xFFF2F9FF), Color(0xFFE1F4FF), Color(0xFFD5EFFF)),
          ),
        ),
    contentAlignment = Alignment.Center,
  ) {
    Column(
      horizontalAlignment = Alignment.CenterHorizontally,
      verticalArrangement = Arrangement.spacedBy(16.dp),
      modifier = Modifier.padding(24.dp),
    ) {
      Image(
        painter = painterResource(id = R.drawable.orgo_link_icon_1797609905222),
        contentDescription = stringResource(R.string.app_name),
        contentScale = ContentScale.Crop,
        modifier = Modifier.size(96.dp).clip(CircleShape),
      )
      Text(
        text = stringResource(R.string.app_name),
        style = MaterialTheme.typography.headlineMedium,
        fontWeight = FontWeight.ExtraBold,
        color = Color(0xFF12384F),
      )
      Text(
        text = stringResource(R.string.loading_subtitle),
        style = MaterialTheme.typography.bodyMedium,
        color = MaterialTheme.colorScheme.onSurfaceVariant,
        textAlign = TextAlign.Center,
      )
      CircularProgressIndicator(
        modifier = Modifier.size(32.dp),
        color = OrgoTeal,
        strokeWidth = 3.dp,
      )
    }
  }
}

@Composable
private fun OfflineErrorOverlay(
  error: WebErrorState,
  onRetry: () -> Unit,
  onOpenBrowser: () -> Unit,
) {
  Box(
    modifier =
      Modifier
        .fillMaxSize()
        .background(MaterialTheme.colorScheme.background)
        .padding(24.dp),
    contentAlignment = Alignment.Center,
  ) {
    Card(
      modifier = Modifier.fillMaxWidth().widthIn(max = 440.dp),
      shape = RoundedCornerShape(20.dp),
      colors = CardDefaults.cardColors(containerColor = MaterialTheme.colorScheme.surface),
      elevation = CardDefaults.cardElevation(defaultElevation = 4.dp),
    ) {
      Column(
        modifier = Modifier.fillMaxWidth().padding(24.dp),
        horizontalAlignment = Alignment.CenterHorizontally,
        verticalArrangement = Arrangement.spacedBy(12.dp),
      ) {
        Box(
          modifier =
            Modifier
              .size(64.dp)
              .clip(CircleShape)
              .background(OrgoBlue.copy(alpha = 0.12f)),
          contentAlignment = Alignment.Center,
        ) {
          Icon(
            imageVector = Icons.Outlined.CloudOff,
            contentDescription = stringResource(R.string.offline_title),
            tint = OrgoBlue,
            modifier = Modifier.size(32.dp),
          )
        }

        Text(
          text = stringResource(R.string.offline_title),
          style = MaterialTheme.typography.titleLarge,
          fontWeight = FontWeight.Bold,
          textAlign = TextAlign.Center,
        )

        Text(
          text = stringResource(R.string.offline_desc),
          style = MaterialTheme.typography.bodyMedium,
          color = MaterialTheme.colorScheme.onSurfaceVariant,
          textAlign = TextAlign.Center,
        )

        if (error.description.isNotBlank()) {
          Text(
            text = error.description,
            style = MaterialTheme.typography.labelSmall,
            color = MaterialTheme.colorScheme.onSurfaceVariant,
            textAlign = TextAlign.Center,
          )
        }

        Spacer(modifier = Modifier.height(4.dp))

        Column(
          modifier = Modifier.fillMaxWidth(),
          verticalArrangement = Arrangement.spacedBy(10.dp),
        ) {
          Button(
            onClick = onRetry,
            colors = ButtonDefaults.buttonColors(containerColor = OrgoBlue),
            modifier = Modifier.fillMaxWidth().height(48.dp).testTag("retry_button"),
          ) {
            Icon(
              imageVector = Icons.Rounded.Refresh,
              contentDescription = null,
              modifier = Modifier.size(18.dp),
            )
            Spacer(modifier = Modifier.size(8.dp))
            Text(text = stringResource(R.string.retry))
          }

          OutlinedButton(
            onClick = onOpenBrowser,
            modifier = Modifier.fillMaxWidth().height(48.dp).testTag("open_browser_button"),
          ) {
            Icon(
              imageVector = Icons.Outlined.OpenInBrowser,
              contentDescription = null,
              modifier = Modifier.size(18.dp),
            )
            Spacer(modifier = Modifier.size(8.dp))
            Text(text = stringResource(R.string.open_in_browser))
          }
        }
      }
    }
  }
}

private fun extractMimeTypes(params: WebChromeClient.FileChooserParams?): List<String> {
  val raw = params?.acceptTypes ?: return emptyList()
  return raw
    .flatMap { it.split(",") }
    .map { it.trim() }
    .filter { it.isNotEmpty() && it.contains("/") }
    .distinct()
}

private fun parseChooserResult(
  resultCode: Int,
  data: Intent?,
  cameraFile: File?,
  cameraUri: Uri?,
): Array<Uri>? {
  if (resultCode != Activity.RESULT_OK) return null

  val results = mutableListOf<Uri>()
  val clip = data?.clipData
  if (clip != null) {
    for (i in 0 until clip.itemCount) {
      clip.getItemAt(i)?.uri?.let { results.add(it) }
    }
  }
  data?.data?.let { results.add(it) }

  if (results.isEmpty() && cameraUri != null && cameraFile != null && cameraFile.length() > 0L) {
    results.add(cameraUri)
  }

  return if (results.isNotEmpty()) results.toTypedArray() else null
}

private fun openInBrowser(context: Context, url: String) {
  runCatching {
    context.startActivity(
      Intent(Intent.ACTION_VIEW, Uri.parse(url)).apply {
        addFlags(Intent.FLAG_ACTIVITY_NEW_TASK)
      },
    )
  }
}
