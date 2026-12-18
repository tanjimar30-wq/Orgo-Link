package com.example

import android.content.Intent
import android.os.Bundle
import androidx.activity.ComponentActivity
import androidx.activity.compose.setContent
import androidx.activity.enableEdgeToEdge
import androidx.activity.viewModels
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.setValue
import com.example.ui.OrgoAppScreen
import com.example.ui.theme.OrgoLinkTheme

class MainActivity : ComponentActivity() {
  private val viewModel: OrgoViewModel by viewModels()
  private var deepLinkUrl by mutableStateOf<String?>(null)

  override fun onCreate(savedInstanceState: Bundle?) {
    super.onCreate(savedInstanceState)
    enableEdgeToEdge()

    val startUrl = OrgoConfig.resolveInitialUrl(intent?.data)

    setContent {
      OrgoLinkTheme {
        OrgoAppScreen(
          viewModel = viewModel,
          initialUrl = startUrl,
          incomingDeepLinkUrl = deepLinkUrl,
          onDeepLinkConsumed = { deepLinkUrl = null },
          onExitApp = { finish() },
        )
      }
    }
  }

  override fun onNewIntent(intent: Intent) {
    super.onNewIntent(intent)
    setIntent(intent)
    val uri = intent.data
    if (OrgoConfig.isInternalUri(uri)) {
      deepLinkUrl = uri.toString()
    }
  }
}
