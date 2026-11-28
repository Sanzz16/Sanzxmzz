package moe.rukamori.archivetune.ui.component

import androidx.compose.material3.AlertDialog
import androidx.compose.runtime.Composable
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Shape
import androidx.compose.foundation.border
import androidx.compose.ui.unit.dp
import androidx.compose.runtime.compositionLocalOf
import androidx.compose.ui.window.DialogProperties
import androidx.compose.material3.MaterialTheme

/** Community visual switch; ArchiveTune's existing music theme remains the default. */
val LocalLiquidGlass = compositionLocalOf { false }
fun Modifier.glassBorder(shape: Shape, glass: Boolean): Modifier = border(1.dp, androidx.compose.ui.graphics.Color.White.copy(alpha = if (glass) .34f else .16f), shape)

@Composable
fun IosAlertDialog(
    onDismissRequest: () -> Unit,
    icon: @Composable (() -> Unit)? = null,
    title: @Composable (() -> Unit)? = null,
    text: @Composable (() -> Unit)? = null,
    confirmButton: @Composable () -> Unit,
    dismissButton: (@Composable (() -> Unit))? = null,
    properties: DialogProperties = DialogProperties(),
    shape: Shape = MaterialTheme.shapes.extraLarge,
) = AlertDialog(
    onDismissRequest = onDismissRequest,
    icon = icon,
    title = title,
    text = text,
    confirmButton = confirmButton,
    dismissButton = dismissButton,
    properties = properties,
    shape = shape,
)
