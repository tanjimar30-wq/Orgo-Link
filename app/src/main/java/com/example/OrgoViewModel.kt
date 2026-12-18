package com.example

import android.Manifest
import android.webkit.JsResult
import android.webkit.PermissionRequest
import androidx.lifecycle.ViewModel
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.update

data class WebErrorState(
  val errorCode: Int,
  val description: String,
  val failingUrl: String,
)

data class JsDialogState(
  val message: String,
  val isConfirm: Boolean,
  val result: JsResult,
)

data class OrgoUiState(
  val currentUrl: String = OrgoConfig.BASE_URL,
  val isInitialLoading: Boolean = true,
  val loadProgress: Int = 0,
  val canGoBack: Boolean = false,
  val errorState: WebErrorState? = null,
  val jsDialog: JsDialogState? = null,
  val pendingWebRtcRequest: PermissionRequest? = null,
  val showCallPermissionRationale: Boolean = false,
  val missingCallPermissions: List<String> = emptyList(),
)

class OrgoViewModel : ViewModel() {
  private val _uiState = MutableStateFlow(OrgoUiState())
  val uiState: StateFlow<OrgoUiState> = _uiState.asStateFlow()

  fun onProgressChanged(progress: Int) {
    _uiState.update { state ->
      state.copy(
        loadProgress = progress,
        isInitialLoading = if (progress >= 85) false else state.isInitialLoading,
      )
    }
  }

  fun onPageStarted(url: String) {
    _uiState.update {
      it.copy(
        currentUrl = url,
        errorState = null,
      )
    }
  }

  fun onPageFinished(url: String, canGoBack: Boolean) {
    _uiState.update {
      it.copy(
        currentUrl = url,
        isInitialLoading = false,
        loadProgress = 100,
        canGoBack = canGoBack,
      )
    }
  }

  fun onNavigationStateChanged(canGoBack: Boolean) {
    _uiState.update { it.copy(canGoBack = canGoBack) }
  }

  fun onMainFrameError(errorCode: Int, description: String, failingUrl: String) {
    _uiState.update {
      it.copy(
        isInitialLoading = false,
        loadProgress = 0,
        errorState = WebErrorState(errorCode, description, failingUrl),
      )
    }
  }

  fun clearError() {
    _uiState.update { it.copy(errorState = null, loadProgress = 10) }
  }

  fun showJsDialog(message: String, isConfirm: Boolean, result: JsResult) {
    _uiState.update { state ->
      // Ensure any prior unresolved JsResult is cancelled before replacing
      state.jsDialog?.result?.cancel()
      state.copy(jsDialog = JsDialogState(message = message, isConfirm = isConfirm, result = result))
    }
  }

  fun resolveJsDialog(confirm: Boolean) {
    val current = _uiState.value.jsDialog ?: return
    if (confirm) current.result.confirm() else current.result.cancel()
    _uiState.update { it.copy(jsDialog = null) }
  }

  fun setPendingWebRtcPermission(
    request: PermissionRequest,
    missingPermissions: List<String>,
    showRationale: Boolean,
  ) {
    _uiState.update { state ->
      state.pendingWebRtcRequest?.let { prev ->
        if (prev !== request) runCatching { prev.deny() }
      }
      state.copy(
        pendingWebRtcRequest = request,
        missingCallPermissions = missingPermissions,
        showCallPermissionRationale = showRationale,
      )
    }
  }

  fun dismissCallPermissionRationale(grantProceed: Boolean) {
    if (!grantProceed) {
      _uiState.value.pendingWebRtcRequest?.let { runCatching { it.deny() } }
      _uiState.update {
        it.copy(
          pendingWebRtcRequest = null,
          showCallPermissionRationale = false,
          missingCallPermissions = emptyList(),
        )
      }
    } else {
      _uiState.update { it.copy(showCallPermissionRationale = false) }
    }
  }

  fun onAndroidPermissionsResult(
    results: Map<String, Boolean>,
    isGranted: (String) -> Boolean,
  ) {
    val req = _uiState.value.pendingWebRtcRequest
    if (req != null) {
      val allowedResources = mutableListOf<String>()
      for (res in req.resources) {
        when (res) {
          PermissionRequest.RESOURCE_AUDIO_CAPTURE -> {
            if (results[Manifest.permission.RECORD_AUDIO] == true || isGranted(Manifest.permission.RECORD_AUDIO)) {
              allowedResources.add(res)
            }
          }
          PermissionRequest.RESOURCE_VIDEO_CAPTURE -> {
            if (results[Manifest.permission.CAMERA] == true || isGranted(Manifest.permission.CAMERA)) {
              allowedResources.add(res)
            }
          }
        }
      }
      if (allowedResources.isNotEmpty()) {
        runCatching { req.grant(allowedResources.toTypedArray()) }
      } else {
        runCatching { req.deny() }
      }
    }
    _uiState.update {
      it.copy(
        pendingWebRtcRequest = null,
        showCallPermissionRationale = false,
        missingCallPermissions = emptyList(),
      )
    }
  }

  override fun onCleared() {
    _uiState.value.jsDialog?.result?.cancel()
    _uiState.value.pendingWebRtcRequest?.let { runCatching { it.deny() } }
    super.onCleared()
  }
}
