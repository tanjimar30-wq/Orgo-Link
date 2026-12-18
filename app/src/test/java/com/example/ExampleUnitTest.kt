package com.example

import org.junit.Assert.assertEquals
import org.junit.Assert.assertFalse
import org.junit.Assert.assertTrue
import org.junit.Test

class ExampleUnitTest {
  @Test
  fun internalHosts_areRecognized() {
    assertTrue(OrgoConfig.isInternalHost("link.orgo.com.bd"))
    assertTrue(OrgoConfig.isInternalHost("www.link.orgo.com.bd"))
    assertTrue(OrgoConfig.isInternalHost("LINK.ORGO.COM.BD"))
    assertFalse(OrgoConfig.isInternalHost("wa.me"))
    assertFalse(OrgoConfig.isInternalHost("facebook.com"))
    assertFalse(OrgoConfig.isInternalHost(null))
  }

  @Test
  fun baseUrl_matchesWebsite() {
    assertEquals("https://link.orgo.com.bd/", OrgoConfig.BASE_URL)
  }
}
