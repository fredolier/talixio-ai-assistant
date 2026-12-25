package com.talixio.talia.core

object Versions {
    /** « 1.10.0 » is newer than « 1.9.3 ». */
    fun newer(a: String, than: String): Boolean {
        val x = numbers(a); val y = numbers(than)
        for (i in 0 until maxOf(x.size, y.size)) { val d = x.getOrElse(i) { 0 } - y.getOrElse(i) { 0 }; if (d != 0) return d > 0 }
        return false
    }
    private fun numbers(v: String) = v.substringBefore('-').split('.').map { it.toIntOrNull() ?: 0 }
}
