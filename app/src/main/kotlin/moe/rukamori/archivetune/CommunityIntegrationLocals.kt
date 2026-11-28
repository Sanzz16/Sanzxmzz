package moe.rukamori.archivetune

import androidx.compose.runtime.staticCompositionLocalOf
import moe.rukamori.archivetune.listentogether.ListenTogetherManager

/** Optional community listen-together session, kept separate from the ArchiveTune player UI. */
val LocalListenTogetherManager = staticCompositionLocalOf<ListenTogetherManager?> { null }
