package io.aiku.droid.ui.app

import androidx.compose.runtime.Composable
import androidx.compose.runtime.CompositionLocalProvider
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.key
import androidx.compose.runtime.remember
import androidx.lifecycle.ViewModel
import androidx.lifecycle.ViewModelStore
import androidx.lifecycle.ViewModelStoreOwner
import androidx.lifecycle.viewmodel.compose.LocalViewModelStoreOwner
import androidx.lifecycle.viewmodel.compose.viewModel

class PersonStores : ViewModel() {

    private var personId: Long? = null
    private var owner: ViewModelStoreOwner? = null

    fun ownerFor(userId: Long): ViewModelStoreOwner {
        val current = owner
        if (current != null && personId == userId) {
            return current
        }
        forget()
        val store = ViewModelStore()
        personId = userId
        return object : ViewModelStoreOwner {
            override val viewModelStore: ViewModelStore = store
        }.also { owner = it }
    }

    fun forget() {
        owner?.viewModelStore?.clear()
        owner = null
        personId = null
    }

    override fun onCleared() = forget()
}

@Composable
fun PersonScope(userId: Long, content: @Composable () -> Unit) {
    val stores: PersonStores = viewModel()
    key(userId) {
        val owner = remember(stores) { stores.ownerFor(userId) }
        CompositionLocalProvider(LocalViewModelStoreOwner provides owner, content = content)
    }
}

@Composable
fun ForgetPerson() {
    val stores: PersonStores = viewModel()
    LaunchedEffect(stores) { stores.forget() }
}
