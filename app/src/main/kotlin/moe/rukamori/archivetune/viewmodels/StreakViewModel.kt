package moe.rukamori.archivetune.viewmodels

import android.content.Context
import androidx.compose.runtime.staticCompositionLocalOf
import androidx.datastore.preferences.core.edit
import androidx.datastore.preferences.core.stringPreferencesKey
import androidx.lifecycle.ViewModel
import androidx.lifecycle.viewModelScope
import dagger.hilt.android.lifecycle.HiltViewModel
import dagger.hilt.android.qualifiers.ApplicationContext
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.flow.MutableStateFlow
import kotlinx.coroutines.flow.StateFlow
import kotlinx.coroutines.flow.asStateFlow
import kotlinx.coroutines.flow.first
import kotlinx.coroutines.launch
import kotlinx.coroutines.withContext
import moe.rukamori.archivetune.community.CommunityApi
import moe.rukamori.archivetune.community.CommunityTokenKey
import moe.rukamori.archivetune.community.StreakDto
import moe.rukamori.archivetune.community.parseStreak
import moe.rukamori.archivetune.utils.dataStore
import org.json.JSONObject
import java.time.LocalDate
import java.time.ZoneId

private val StreakCacheKey = stringPreferencesKey("santrixStreakCacheJson")
private val StreakPendingDateKey = stringPreferencesKey("santrixStreakPendingDate")

 data class StreakUiState(
    val streak: StreakDto? = null,
    val loading: Boolean = true,
    val error: String? = null,
    val offline: Boolean = false,
)

val LocalStreakViewModel = staticCompositionLocalOf<StreakViewModel> {
    error("StreakViewModel belum tersedia")
}

@HiltViewModel
class StreakViewModel @javax.inject.Inject constructor(
    @ApplicationContext private val context: Context,
) : ViewModel() {
    private val _uiState = MutableStateFlow(StreakUiState())
    val uiState: StateFlow<StreakUiState> = _uiState.asStateFlow()

    init {
        viewModelScope.launch { loadCacheAndSync() }
    }

    fun refresh() {
        viewModelScope.launch { sync(forceRead = true) }
    }

    /** Dipanggil setelah playback melewati ambang dengar minimum; tidak mengirim metadata lagu. */
    fun onQualifiedPlayback() {
        viewModelScope.launch {
            val today = LocalDate.now(ZoneId.systemDefault()).toString()
            context.dataStore.edit { prefs ->
                if (prefs[StreakPendingDateKey].isNullOrBlank()) prefs[StreakPendingDateKey] = today
            }
            sync(forceRead = false)
        }
    }

    private suspend fun loadCacheAndSync() {
        val prefs = context.dataStore.data.first()
        val cached = prefs[StreakCacheKey]?.let { decodeCache(it) }
        if (cached != null) _uiState.value = StreakUiState(streak = cached, loading = false, offline = true)
        sync(forceRead = false)
    }

    private suspend fun sync(forceRead: Boolean) {
        val token = context.dataStore.data.first()[CommunityTokenKey]
        if (token.isNullOrBlank()) {
            _uiState.value = _uiState.value.copy(loading = false, error = null)
            return
        }
        _uiState.value = _uiState.value.copy(loading = _uiState.value.streak == null, error = null)
        val prefs = context.dataStore.data.first()
        val pending = prefs[StreakPendingDateKey]
        val timezone = ZoneId.systemDefault().id
        val result = if (!pending.isNullOrBlank()) {
            CommunityApi.recordStreakActivity(token, timezone)
        } else if (forceRead || _uiState.value.streak == null) {
            CommunityApi.streak(token)
        } else {
            return
        }
        if (result.ok) {
            val parsed = runCatching { parseStreak(result.json) }.getOrNull()
            if (parsed != null) {
                context.dataStore.edit { stored ->
                    stored[StreakCacheKey] = encodeCache(parsed)
                    if (!pending.isNullOrBlank()) stored.remove(StreakPendingDateKey)
                }
                _uiState.value = StreakUiState(streak = parsed, loading = false, offline = false)
            } else {
                _uiState.value = _uiState.value.copy(loading = false, error = "Respons streak tidak valid.", offline = true)
            }
        } else {
            _uiState.value = _uiState.value.copy(
                loading = false,
                error = result.error.ifBlank { "Streak belum dapat disinkronkan." },
                offline = true,
            )
        }
    }

    private fun encodeCache(value: StreakDto): String = JSONObject()
        .put("currentStreak", value.currentStreak)
        .put("longestStreak", value.longestStreak)
        .put("lastActiveDate", value.lastActiveDate)
        .put("activeDays", value.activeDays)
        .put("timezone", value.timezone)
        .put("updatedAt", value.updatedAt)
        .toString()

    private fun decodeCache(value: String): StreakDto? = runCatching {
        val o = JSONObject(value)
        StreakDto(
            currentStreak = o.optInt("currentStreak"),
            longestStreak = o.optInt("longestStreak"),
            lastActiveDate = o.optString("lastActiveDate"),
            activeDays = o.optInt("activeDays"),
            timezone = o.optString("timezone", "UTC"),
            updatedAt = o.optLong("updatedAt"),
        )
    }.getOrNull()
}
