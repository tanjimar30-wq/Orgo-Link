package com.example.ui.theme

import android.os.Build
import androidx.compose.foundation.isSystemInDarkTheme
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.darkColorScheme
import androidx.compose.material3.dynamicDarkColorScheme
import androidx.compose.material3.dynamicLightColorScheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext

private val DarkColorScheme =
  darkColorScheme(
    primary = OrgoTeal,
    onPrimary = Color.White,
    secondary = OrgoBlue,
    onSecondary = Color.White,
    tertiary = OrgoPurple,
    background = OrgoDarkBackground,
    surface = OrgoDarkSurface,
    onBackground = OrgoDarkOnSurface,
    onSurface = OrgoDarkOnSurface,
  )

private val LightColorScheme =
  lightColorScheme(
    primary = OrgoBlue,
    onPrimary = Color.White,
    secondary = OrgoTeal,
    onSecondary = Color.White,
    tertiary = OrgoPurple,
    background = OrgoBackground,
    surface = OrgoSurface,
    onBackground = OrgoInk,
    onSurface = OrgoInk,
    surfaceVariant = Color(0xFFE7F5FF),
    onSurfaceVariant = OrgoMuted,
    outline = OrgoLine,
  )

@Composable
fun OrgoLinkTheme(
  darkTheme: Boolean = isSystemInDarkTheme(),
  dynamicColor: Boolean = false,
  content: @Composable () -> Unit,
) {
  val colorScheme =
    when {
      dynamicColor && Build.VERSION.SDK_INT >= Build.VERSION_CODES.S -> {
        val context = LocalContext.current
        if (darkTheme) dynamicDarkColorScheme(context) else dynamicLightColorScheme(context)
      }
      darkTheme -> DarkColorScheme
      else -> LightColorScheme
    }

  MaterialTheme(colorScheme = colorScheme, typography = Typography, content = content)
}
