---
title: Who makes what
summary: Teach aiku which artisans usually make each category or artefact, so the To produce list sorts itself into people's piles. A recommendation, never a lock.
date: 2026-12-09
tags: production, crafts, hr
category: production
help_routes: grp.org.productions.show.crafts.artefact_departments, grp.org.productions.show.crafts.artefact_families, grp.org.productions.show.crafts.artefacts
series: Ordering from partners
order: 5
---

<aside class="tldr">
For the factory manager or planner. Two small pieces of setup make the <a href="/docs/fulfilling-partner-orders">To produce</a> list useful: put artefacts into <b>categories</b> (called departments on screen), and attach the <b>artisans</b> who usually make each category or artefact. After that the <i>By artisan</i> view builds each person's pile on its own. Nothing here stops a job going to someone else; it only says who normally does it.
</aside>

## Categories and families

An artefact is one thing the factory makes. A category, a **department** on screen, is a shelf of them: bath bombs, soap, essential oils, a brand range. Every artefact belongs to at most one department. Inside a department, **families** are a finer grouping, the same as the product families in the catalogue: the lavender bath bombs, the citrus ones. Families are optional and only help you find things; nothing is planned by family.

- **Factory → Crafts → Artefacts** has three tabs: **Departments**, **Families** and **All artefacts**. Open a department or a family to see its artefacts, and use the **new** button on either tab to create one.
- To move artefacts, tick them on any artefact list and use **Move to department** or **Move to family**.
- Deleting a family leaves its artefacts in place, without a family.
- A whole catalogue of artefacts, or of raw materials, can be loaded at once with the **upload** button on the list.

Departments drive two things: the *By category* view of the To produce list, and the fallback for artisans, explained next.

## Artisans

On every department page and every artefact page there is a row under the title: **Usually made by**. Families do not have one.

- Pick a name from **Add artisan…** to attach someone. Only working employees of your organisation are offered.
- Attach as many people as you like. The first one is highlighted; that is the default owner.
- Click the small cross on a chip to detach. Order matters: the first person attached stays first until removed.

aiku reads it like this. For a line in To produce it looks at the artefact first. If the artefact has artisans, the first one owns the line. If not, it looks at the artefact's department and takes the first artisan there. If neither has anyone, the line sits under *Unassigned*, and on the Board the *Who makes it?* question comes with no name proposed.

So the cheap way to set up a factory is: attach artisans to departments, and only touch individual artefacts for the exceptions. One person makes all the soap except the one loaf that needs the other pair of hands.

## Sharing one job between artisans

A big line can be shared. On the job order, next to the quantity of a line, click **Split / Assign multiple artisans**. Pick an artisan for each row and the units they make; **Add artisan** adds a row. The rows must add up to the line total exactly, the box turns green when they do. **Save assignments**.

- Each row becomes a sub-job, named after the job order with a letter: JOaroma-0101-A, -B, -C. All of them carry the same batch code, so the stock lands as one batch.
- On the floor each artisan sees only their own part as theirs. Time, units and pay are credited to whoever logs the session, as always.
- The line shows the total progress of all its parts, and a table of sub-jobs with each artisan's target, units done, status, time and reward.
- Open the same button again to move units or change names. A part someone already started cannot be removed or set below what is already made. The first row always stays.
- Once anything from the line has been received into stock, it can no longer be split.

### Sharing just one step

When only one step needs more hands, such as Making 1,128 steamers or Packing, split that step instead of the whole job. In the same **Split / Assign multiple artisans** box, choose the step under **What to split**. Give each artisan their quantity, or press **Split evenly**. The rows must add up to the step total. **Save assignments**.

- The other steps, the mixes and the booking into stock stay as one job: no extra job orders.
- On the tablet each artisan sees only their share, and they can work on it at the same time. Their sessions, targets, bands and pay are recorded as usual.
- The step is done when every share is done. Later steps can start on what is finished so far, as always.
- If an artisan makes more than their share, the extra comes off what the others still have to make. If they tap **My part is finished** with some left, the rest goes to whoever has most left.
- On the job order the step shows each artisan's progress. **Change split** moves units between them, adds someone, or **Back to one artisan** returns the step to a single person. A share cannot go below what that artisan has already made.
- Steps weighed in kg, mixes shared between lines and steps combined into one batch cannot be split this way. A job with a split step cannot be split into sub-jobs until the step is back to one artisan.

## Steps that assign their order jobs automatically

Some work is done to order by one person, such as filling oils to order. For those steps you can skip the planner altogether. Open the step under **Factory → Operations → Tasks**, press edit, and pick a name or a work area in **Assign to order jobs automatically**.

- When an order puts a product with that step on To produce, aiku makes the job right away: one job per order, with all of that order's lines for the step.
- A name gets every job. A work area gives each job to the least busy artisan of the area who is clocked in today or was on the tablet in the last week. If nobody qualifies, the line waits on To produce as usual.
- On the tablet the jobs come oldest order first, and each line shows its order, so the artisan finishes one order at a time and it can go to the warehouse.
- If the customer changes or cancels the order before anyone starts the job, the job goes back and is made again from the new order. Once someone has started it, it stays as it is.
- Products made in batches of more than one stay on To produce for the planner, so small orders can share a batch.
- Restock lines and lines from partners are never assigned this way.
- Clear the field to go back to assigning by hand. Lines already on a job keep their job.

## What it is not

- **Not a guard.** Job orders and task sessions do not check it. Anyone can make anything, and the planner can pick any name when a card is dropped in *Assigned*.
- **Not a skills record.** It says who usually does it, which is a fair hint of who is good at it, but nobody is scored on it.
- **Not history.** Who actually made what is under **Factory → Artisans → Performance**, built from closed task sessions.
- **Not the roster.** Who counts as an artisan at all is the *Open job orders per artisan* strip on To produce, where a cross hides someone who does not make things.

<aside class="wayfinder"><strong>Where to click in aiku</strong>
<ul>
<li><b>Departments and families:</b> your organisation → <b>Factory</b> → <b>Crafts</b> → <b>Artefacts</b> → <b>Departments</b> or <b>Families</b> tab.</li>
<li><b>Move artefacts:</b> tick artefacts on any artefact list → <b>Move to department</b> or <b>Move to family</b>.</li>
<li><b>Attach an artisan:</b> open a department or an artefact → <b>Usually made by</b> → <b>Add artisan…</b>. Detach with the cross on the chip.</li>
<li><b>See the effect:</b> <b>Factory</b> → <b>To produce</b> → <b>By artisan</b>.</li>
</ul>
</aside>

<aside class="wayfinder"><strong>Permissions you need</strong>
<ul>
<li>Attaching and detaching artisans: the <b>Production floor supervisor</b> position for the factory, or organisation supervisor. Positions are set on the employee record under Human Resources. Everyone who can see the page sees the names.</li>
<li>Creating departments and families, moving artefacts, uploading: organisation supervisor. No factory position covers this yet.</li>
</ul>
</aside>
