package com.talixio.talia.core

import java.util.Locale
import kotlin.test.BeforeTest
import kotlin.test.Test
import kotlin.test.assertEquals
import kotlin.test.assertNull

class AnswerTest {
    @BeforeTest fun english() = Locale.setDefault(Locale.US)

    @Test fun `text and cards, in their order`() {
        val answer = "Voilà.\n---\nLe mois :\n```card\n{\"type\":\"number\",\"title\":\"Ventes\",\"value\":4300,\"unit\":\"€\",\"delta\":null}\n```\nFin"
        assertEquals(listOf(Piece.Text("Le mois :"), Piece.Figure("Ventes", "4,300", "€", "", ""), Piece.Text("Fin")), Answer.shown(answer).map { if (it is Piece.Figure) it.copy(delta = "") else it })
    }

    @Test fun `a card before the line is shown, the words there are only said`() {
        assertEquals(1, Answer.shown("Dit.\n```card\n{\"type\":\"table\",\"title\":\"T\",\"columns\":[\"a\"],\"rows\":[[1],[null]]}\n```").size)
        assertEquals(emptyList(), Answer.shown("Dit seulement."))
    }

    @Test fun `a table and a curve`() {
        assertEquals(Piece.Table("T", listOf("a", "b"), listOf(listOf("x", "1.5"), listOf("", "true"))), Answer.card("""{"type":"table","title":"T","columns":["a","b"],"rows":[["x",1.5],[null,true],"no"]}"""))
        assertEquals(Piece.Curve("C", listOf("Mon" to 1.0, "Tue" to 3.0), ""), Answer.card("""{"type":"line","title":"C","points":[["Mon",1],["bad","x"],["Tue",3]]}"""))
    }

    @Test fun `what is not a card stays as written`() {
        for (bad in listOf("not json", "{}", """{"type":"line","points":[["a",1]]}""", """{"type":"number","value":null}""", """{"type":"table"}""")) assertNull(Answer.card(bad), bad)
        assertEquals(listOf(Piece.Code("not json")), Answer.pieces("```card\nnot json\n```"))
        assertEquals(listOf(Piece.Code("ls")), Answer.pieces("```sh\nls\n```"))
    }

    @Test fun `a table written in Markdown is a table`() {
        assertEquals(listOf(Piece.Text("Avant"), Piece.Table("", listOf("Nom", "€"), listOf(listOf("Morel", "1 460"))), Piece.Text("Après")),
            Answer.pieces("Avant\n| Nom | € |\n|---|--:|\n| **Morel** | 1 460 |\nAprès"))
        assertEquals(listOf(Piece.Text("| seul |")), Answer.pieces("| seul |"))
    }

    @Test fun `headings, lists, bold and links`() {
        assertEquals(listOf(Markdown.Line(Markdown.Kind.HEADING, listOf(Markdown.Span("Titre"))),
            Markdown.Line(Markdown.Kind.BULLET, listOf(Markdown.Span("un "), Markdown.Span("fort", bold = true), Markdown.Span(" mot"))),
            Markdown.Line(Markdown.Kind.PLAIN, listOf(Markdown.Span("Voir "), Markdown.Span("la page", link = "https://x.example"), Markdown.Span(", "), Markdown.Span("le fichier", link = "api/files/3"), Markdown.Span(" et "), Markdown.Span("ls")))),
            Markdown.lines("## Titre\n\n- [ ] un **fort** mot\nVoir [la page](https://x.example), [le fichier](api/files/3) et `ls`"))
    }

    @Test fun `a link that is not of the web stays text`() {
        for (bad in listOf("javascript:alert(1)", "intent://x", "file:///etc", "//evil.example")) assertEquals("", Markdown.line("[x]($bad)").spans.first().link, bad)
    }
}
